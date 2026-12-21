<?php

/**
 * MigrateApprovalChainsToTasks: the one-way data migration of the approval
 * consolidation (flow-approval-consolidation design, Migration Plan 2-8).
 *
 * Every approval chain becomes a task template (derived, deterministic);
 * every `(chain, object)` step set becomes ONE task sequence; every step
 * becomes a task at its own ordinal with its role as candidate group, its
 * requester, and its original creation time. Terminal steps migrate their
 * decision into the task audit, attributed to the ORIGINAL decider with the
 * original comment and time, marked as migrated. Reconciliation columns are
 * written on both sides (`legacy_step_id` on the task,
 * `migrated_task_uuid` on the kept step row), and every stage is guarded on
 * them so a second run changes nothing.
 *
 * Tasks are inserted through the mappers directly, NOT through
 * `TaskService`: the service's verbs announce terminality after commit, and
 * a migration replaying history must not re-fire sequence advancement,
 * auto-advance transitions or timer cancellation for decisions that
 * happened months ago. No event leaves this step.
 *
 * The verification at the end FAILS LOUDLY, naming the chain, the object
 * and the step: a partially migrated database must never report success.
 * The legacy tables are NOT dropped, and the cutover timestamp lands in app
 * config under `approval_consolidation_cutover`, where an operator deciding
 * about a rollback will find it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequenceMapperInterface;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;
use OCA\OpenRegister\Repair\Support\RepairPlatform;
use OCA\OpenRegister\Repair\Support\ApprovalTaskStores;
use OCA\OpenRegister\Repair\Support\ChainMigrationRun;
use OCA\OpenRegister\Repair\Support\SequenceMigrationRun;
use OCA\OpenRegister\Repair\Support\ApprovalMigrationCheck;
use OCA\OpenRegister\Repair\Support\ChainTaskTemplate;
use OCA\OpenRegister\Repair\Support\MigratedTaskRecords;

/**
 * Converts chains to templates, step sets to sequences and steps to tasks.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4() is the codebase's uuid idiom.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The migration touches both
 * worlds by definition: the legacy tables it reads and every store a task is
 * made of.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The branching IS the
 * contract: per-status mapping, per-stage idempotency guards and a five-part
 * verification, each required by the spec to exist separately.
 */
class MigrateApprovalChainsToTasks implements IRepairStep {

	/**
	 * The acting identity recorded on migration-created audit entries.
	 *
	 * @var string
	 */
	public const ACTOR = 'migration:flow-approval-consolidation';

	/**
	 * The app-config key carrying the cutover timestamp.
	 *
	 * @var string
	 */
	public const CUTOVER_CONFIG_KEY = 'approval_consolidation_cutover';

	/**
	 * The task state a legacy step status migrates to.
	 *
	 * @var array<string, string>
	 */
	private const STATE_BY_STATUS = [
		'pending' => Task::STATE_ENABLED,
		'waiting' => Task::STATE_AVAILABLE,
		'approved' => 'approved',
		'rejected' => 'rejected',
	];

	/**
	 * Reads the legacy tables and writes the reconciliation column.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * Inserts tasks (insert dispatches nothing).
	 *
	 * @var TaskMapper
	 */
	private readonly TaskMapper $tasks;

	/**
	 * Inserts one sequence per (chain, object).
	 *
	 * @var TaskSequenceMapperInterface
	 */
	private readonly TaskSequenceMapperInterface $sequences;

	/**
	 * Records the cutover timestamp.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $config;

	/**
	 * Diagnostics.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Validates and builds each migrated task. Stateless and dependency-free,
	 * so the step owns its instance instead of taking it from the container.
	 *
	 * @var TaskBuilder
	 */
	private readonly TaskBuilder $builder;

	/**
	 * Checks the migrated tasks against the approval steps after the run.
	 *
	 * @var ApprovalMigrationCheck
	 */
	private readonly ApprovalMigrationCheck $check;

	/**
	 * Builds the task template of an approval chain.
	 *
	 * @var ChainTaskTemplate
	 */
	private readonly ChainTaskTemplate $template;

	/**
	 * Indexes a migrated task's candidates and writes its audit entries.
	 *
	 * @var MigratedTaskRecords
	 */
	private readonly MigratedTaskRecords $records;

	/**
	 * Constructor.
	 *
	 * @param RepairPlatform     $platform Database connection, app config and logger.
	 * @param ApprovalTaskStores $stores   Task, candidate, audit and sequence stores.
	 */
	public function __construct(
		RepairPlatform $platform,
		ApprovalTaskStores $stores,
	) {
		$this->builder = new TaskBuilder();
		$this->db = $platform->db;
		$this->tasks = $stores->tasks;
		$this->sequences = $stores->sequences;
		$this->config = $platform->config;
		$this->logger = $platform->logger;
		$this->check = new ApprovalMigrationCheck(db: $platform->db, tasks: $stores->tasks);
		$this->template = new ChainTaskTemplate();
		$this->records = new MigratedTaskRecords(candidates: $stores->candidates, audits: $stores->audits);

	}//end __construct()

	/**
	 * The repair step's name, shown by `occ maintenance:repair`.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getName(): string {
		return 'Migrate OpenRegister approval chains and steps onto task sequences';
	}//end getName()

	/**
	 * Run the migration: chains to templates, steps to tasks, then verify.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the verification cannot reconcile.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$chains = $this->rows(sql: 'SELECT * FROM `*PREFIX*openregister_approval_chains`');
		} catch (Throwable $absent) {
			// A fresh install may not carry the legacy tables at repair time.
			$output->info('No legacy approval tables found; nothing to migrate.');

			return;
		}

		$migrated = 0;
		foreach ($chains as $chain) {
			$migrated += $this->migrateChain(chain: $chain);
		}

		$this->check->run();
		$this->recordCutover(migrated: $migrated);

		$output->info(sprintf('Approval migration verified; %d step(s) migrated onto tasks this run.', $migrated));
	}//end run()

	/**
	 * Record the moment of cutover once, on the first run that migrated anything.
	 *
	 * @param int $migrated The number of steps migrated this run
	 *
	 * @return void
	 */
	private function recordCutover(int $migrated): void {
		if ($migrated > 0 && $this->config->getValueString('openregister', self::CUTOVER_CONFIG_KEY, '') === '') {
			$this->config->setValueString('openregister', self::CUTOVER_CONFIG_KEY, (new DateTime())->format('c'));
		}
	}//end recordCutover()

	/**
	 * Migrate every (object) step set of one chain.
	 *
	 * @param array<string, mixed> $chain The legacy chain row.
	 *
	 * @return int How many steps were migrated this run.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	private function migrateChain(array $chain): int {
		$byObject = $this->stepsByObject(chain: $chain);
		$run = new ChainMigrationRun(chain: $chain, template: $this->template->of(chain: $chain, schemaId: self::schemaIdOf(chain: $chain)));
		$migrated = 0;
		foreach ($byObject as $objectSteps) {
			$migrated += $this->migrateStepSet(run: $run, steps: $objectSteps);
		}

		return $migrated;
	}//end migrateChain()

	/**
	 * The legacy steps of one chain, grouped per object in step order.
	 *
	 * @param array $chain The legacy chain row
	 *
	 * @return array<string, list<array>> The steps per object uuid
	 */
	private function stepsByObject(array $chain): array {
		$steps = $this->rows(
			sql: 'SELECT * FROM `*PREFIX*openregister_approval_steps` WHERE `chain_id` = ? ORDER BY `object_uuid`, `step_order`',
			params: [(int)$chain['id']]
		);

		$byObject = [];
		foreach ($steps as $step) {
			$byObject[(string)$step['object_uuid']][] = $step;
		}

		return $byObject;
	}//end stepsByObject()

	/**
	 * Migrate one (chain, object) step set onto one sequence.
	 *
	 * Idempotent per step: a step carrying `migrated_task_uuid` is never
	 * touched again, and the sequence is recovered from an already-migrated
	 * sibling rather than opened a second time; the first pending step's
	 * ordinal is a new sequence's cursor.
	 *
	 * @param ChainMigrationRun                $run   The chain and its derived template.
	 * @param array<int, array<string, mixed>> $steps One object's step rows, ordinal order.
	 *
	 * @return int How many steps were migrated this run.
	 */
	private function migrateStepSet(ChainMigrationRun $run, array $steps): int {
		$unmigrated = array_filter($steps, static fn (array $step): bool => trim((string)($step['migrated_task_uuid'] ?? '')) === '');
		if ($unmigrated === []) {
			return 0;
		}

		$sequenceRun = new SequenceMigrationRun(
			sequence: ($this->recoveredSequence(steps: $steps) ?? $this->openSequence(run: $run, steps: $steps)),
			chainName: (string)$run->chain['name']
		);
		foreach ($unmigrated as $step) {
			$this->migrateStep(run: $sequenceRun, step: $step);
		}

		return count($unmigrated);
	}//end migrateStepSet()

	/**
	 * The sequence an already-migrated sibling step belongs to, or null.
	 *
	 * @param array<int, array<string, mixed>> $steps The set's step rows.
	 *
	 * @return TaskSequence|null The recovered sequence.
	 */
	private function recoveredSequence(array $steps): ?TaskSequence {
		foreach ($steps as $step) {
			$taskUuid = trim((string)($step['migrated_task_uuid'] ?? ''));
			if ($taskUuid === '') {
				continue;
			}

			$sequence = $this->sequenceOfTask(taskUuid: $taskUuid);
			if ($sequence !== null) {
				return $sequence;
			}
		}

		return null;
	}//end recoveredSequence()

	/**
	 * The sequence an already migrated task sits in; null, and a warning, when either is gone.
	 *
	 * @param string $taskUuid The migrated task's uuid
	 *
	 * @return TaskSequence|null
	 */
	private function sequenceOfTask(string $taskUuid): ?TaskSequence {
		try {
			$existing = $this->tasks->findByUuid(uuid: $taskUuid);
			$sequenceUuid = trim((string)$existing->getSequenceUuid());
			if ($sequenceUuid !== '') {
				return $this->sequences->findByUuid(uuid: $sequenceUuid);
			}
		} catch (Throwable $gone) {
			$this->logger->warning(
				'[MigrateApprovalChainsToTasks] Reconciliation points at a missing task or sequence: ' . $gone->getMessage()
			);
		}

		return null;
	}//end sequenceOfTask()

	/**
	 * Open and insert a new sequence for a step set.
	 *
	 * @param ChainMigrationRun                $run   The chain and its derived template.
	 * @param array<int, array<string, mixed>> $steps The set's step rows, all about one object.
	 *
	 * @return TaskSequence The inserted sequence.
	 */
	private function openSequence(ChainMigrationRun $run, array $steps): TaskSequence {
		$sequence = $this->anchoredSequence(run: $run, steps: $steps);
		$this->applyProgress(sequence: $sequence, steps: $steps);

		return $this->sequences->insert($sequence);
	}//end openSequence()

	/**
	 * A new sequence on the chain's template, anchored on the object the steps are about.
	 *
	 * @param ChainMigrationRun $run   The chain being migrated and its template
	 * @param array             $steps The object's steps (non-empty)
	 *
	 * @return TaskSequence The sequence, not yet stored
	 */
	private function anchoredSequence(ChainMigrationRun $run, array $steps): TaskSequence {
		$template = $run->template;
		$sequence = new TaskSequence();
		$sequence->setUuid(Uuid::v4()->toRfc4122());
		$sequence->setTemplateId((string)$template['templateId']);
		$sequence->setTemplateVersion((int)$template['templateVersion']);
		$sequence->setTemplateSnapshot($template);
		$sequence->setAnchorObjectUuid((string)$steps[0]['object_uuid']);
		$sequence->setSchemaId(self::schemaIdOf(chain: $run->chain));
		$sequence->setChainKey((string)$run->chain['name']);
		$sequence->setRequesterId($this->firstRequester(steps: $steps));

		return $sequence;
	}//end anchoredSequence()

	/**
	 * Set where the sequence stands: its cursor, status, outcome and when it opened and closed.
	 *
	 * @param TaskSequence $sequence The sequence being opened
	 * @param array        $steps    The object's steps (non-empty)
	 *
	 * @return void
	 */
	private function applyProgress(TaskSequence $sequence, array $steps): void {
		[$status, $outcome] = $this->sequenceOutcome(steps: $steps);
		$pending = array_filter($steps, static fn (array $step): bool => (string)$step['status'] === 'pending');
		$sequence->setPositionCursor($this->firstOrdinal(steps: $pending) ?? (int)($steps[0]['step_order'] ?? 1));
		$sequence->setStatus($status);
		$sequence->setOutcome($outcome);
		$sequence->setOpenedAt($this->parseDbDate(value: ($steps[0]['created'] ?? null)) ?? new DateTime());
		if ($status !== TaskSequence::STATUS_RUNNING) {
			$sequence->setClosedAt(new DateTime());
		}
	}//end applyProgress()

	/**
	 * The schema a legacy chain belongs to, or null for a chain without one.
	 *
	 * @param array $chain The legacy chain row
	 *
	 * @return int|null
	 */
	private static function schemaIdOf(array $chain): ?int {
		$schemaId = ($chain['schema_id'] ?? null);
		if ($schemaId === null) {
			return null;
		}

		return (int)$schemaId;
	}//end schemaIdOf()

	/**
	 * The (status, outcome) a migrated step set closes with.
	 *
	 * Rejected wins, then fully approved, then running while anything is
	 * open; a set with nothing open and nothing approved is closed as
	 * terminated, never left running (Migration Plan step 5).
	 *
	 * @param array<int, array<string, mixed>> $steps The set's step rows.
	 *
	 * @return array{0: string, 1: string|null} Status and outcome.
	 */
	private function sequenceOutcome(array $steps): array {
		$statuses = array_map(static fn (array $step): string => (string)$step['status'], $steps);
		if (in_array('rejected', $statuses, true) === true) {
			return [TaskSequence::STATUS_REJECTED, 'rejected'];
		}

		if ($statuses !== [] && array_diff($statuses, ['approved']) === []) {
			return [TaskSequence::STATUS_COMPLETED, 'approved'];
		}

		if (in_array('pending', $statuses, true) === false && in_array('waiting', $statuses, true) === false) {
			return [TaskSequence::STATUS_TERMINATED, 'terminated'];
		}

		return [TaskSequence::STATUS_RUNNING, null];
	}//end sequenceOutcome()

	/**
	 * The first recorded requester in a step set, or null.
	 *
	 * @param array<int, array<string, mixed>> $steps The set's step rows.
	 *
	 * @return string|null The requester uid.
	 */
	private function firstRequester(array $steps): ?string {
		foreach ($steps as $step) {
			$candidate = trim((string)($step['requester_id'] ?? ''));
			if ($candidate !== '') {
				return $candidate;
			}
		}

		return null;
	}//end firstRequester()

	/**
	 * Convert ONE step row into a task, its candidates and its audit.
	 *
	 * @param SequenceMigrationRun $run  The owning sequence and the chain's name.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-decided-approval-keeps-its-decision-its-actor-and-its-comment
	 */
	private function migrateStep(SequenceMigrationRun $run, array $step): void {
		$persisted = $this->tasks->insert($this->taskFor(run: $run, step: $step));
		$this->records->indexCandidates(task: $persisted);
		$this->records->auditMigration(task: $persisted, step: $step);

		if ($persisted->isInTerminalState() === true) {
			$this->records->auditDecision(task: $persisted, step: $step);
		}

		$update = $this->db->getQueryBuilder();
		$update->update('openregister_approval_steps')
			->set('migrated_task_uuid', $update->createNamedParameter((string)$persisted->getUuid()))
			->where($update->expr()->eq('id', $update->createNamedParameter((int)$step['id'])));
		$update->executeStatement();
	}//end migrateStep()

	/**
	 * Build the task one step row becomes, keeping its original provenance.
	 *
	 * @param SequenceMigrationRun $run  The owning sequence and the chain's name.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return Task The unsaved task.
	 */
	private function taskFor(SequenceMigrationRun $run, array $step): Task {
		$task = $this->builder->fromData(data: $this->taskData(run: $run, step: $step), actor: self::ACTOR);

		// Provenance the builder does not take from boundary data: the
		// ORIGINAL creation time, decider and decision time survive.
		$task->setCreated($this->parseDbDate(value: ($step['created'] ?? null)));
		if ($task->isInTerminalState() === true) {
			$task->setCompletedBy($this->nullableString(value: ($step['decided_by'] ?? null)));
			$task->setCompletedAt($this->parseDbDate(value: ($step['decided_at'] ?? null)));
			$task->setComment($this->nullableString(value: ($step['comment'] ?? null)));
		}

		return $task;
	}//end taskFor()

	/**
	 * The boundary data the task builder validates for one step row.
	 *
	 * @param SequenceMigrationRun $run  The owning sequence and the chain's name.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return array<string, mixed> The task data.
	 */
	private function taskData(SequenceMigrationRun $run, array $step): array {
		return [
			'title' => sprintf('Approve %s (step %d)', $run->chainName, (int)$step['step_order']),
			'description' => $this->taskDescription(run: $run, step: $step),
			'state' => (self::STATE_BY_STATUS[(string)$step['status']] ?? Task::STATE_AVAILABLE),
			'performerType' => Task::PERFORMER_GROUP,
			'candidateGroups' => self::candidateGroupsOf(step: $step),
			'routingStrategy' => 'single-role',
			'objectUuid' => (string)$step['object_uuid'],
			'sequencePosition' => (int)$step['step_order'],
			'legacyStepId' => (int)$step['id'],
		] + self::sequenceFields(sequence: $run->sequence);
	}//end taskData()

	/**
	 * The groups that may act on a step's task: its role, or none for a step without one.
	 *
	 * @param array $step The legacy step row
	 *
	 * @return list<string>|null
	 */
	private static function candidateGroupsOf(array $step): ?array {
		$role = trim((string)$step['role']);
		if ($role === '') {
			return null;
		}

		return [$role];
	}//end candidateGroupsOf()

	/**
	 * The task fields that come from the sequence the task sits in.
	 *
	 * @param TaskSequence $sequence The sequence
	 *
	 * @return array<string, mixed>
	 */
	private static function sequenceFields(TaskSequence $sequence): array {
		return [
			'requester' => $sequence->getRequesterId(),
			'schemaId' => $sequence->getSchemaId(),
			'templateId' => $sequence->getTemplateId(),
			'templateVersion' => $sequence->getTemplateVersion(),
			'sequenceUuid' => $sequence->getUuid(),
		];
	}//end sequenceFields()

	/**
	 * The description a migrated task carries.
	 *
	 * @param SequenceMigrationRun $run  The owning sequence and the chain's name.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return string The description.
	 */
	private function taskDescription(SequenceMigrationRun $run, array $step): string {
		return sprintf(
			'Approval step %d for %s on object %s, migrated from the retired approval chain engine.',
			(int)$step['step_order'],
			$run->chainName,
			(string)$step['object_uuid']
		);
	}//end taskDescription()

	/**
	 * The lowest ordinal among a set of step rows, or null.
	 *
	 * @param array<int, array<string, mixed>> $steps The step rows.
	 *
	 * @return int|null The lowest `step_order`, or null for an empty set.
	 */
	private function firstOrdinal(array $steps): ?int {
		$ordinals = array_map(static fn (array $step): int => (int)$step['step_order'], $steps);
		if ($ordinals === []) {
			return null;
		}

		return min($ordinals);
	}//end firstOrdinal()

	/**
	 * Run a read query and fetch every row.
	 *
	 * @param string $sql The statement.
	 * @param array<int, mixed> $params Positional parameters.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rows(string $sql, array $params = []): array {
		$result = $this->db->executeQuery($sql, $params);
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rows()

	/**
	 * Parse a database datetime string, tolerating null.
	 *
	 * @param mixed $value The raw column value.
	 *
	 * @return DateTime|null The parsed time, or null.
	 */
	private function parseDbDate(mixed $value): ?DateTime {
		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return null;
		}

		try {
			return new DateTime($text);
		} catch (Throwable $unparsable) {
			return null;
		}
	}//end parseDbDate()

	/**
	 * A trimmed string, or null when empty.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The string, or null.
	 */
	private function nullableString(mixed $value): ?string {
		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return null;
		}

		return $text;
	}//end nullableString()
}//end class
