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
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskCandidateMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;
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
	 * Deterministic template-id namespace. MUST equal the one
	 * {@see \OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller}
	 * derives from, so the gate finds the sequences this step opens.
	 *
	 * @var string
	 */
	private const TEMPLATE_ID_NS = 'or-approval-template';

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
	 * @var TaskMapperInterface
	 */
	private readonly TaskMapperInterface $tasks;

	/**
	 * Maintains the candidate index.
	 *
	 * @var TaskCandidateMapperInterface
	 */
	private readonly TaskCandidateMapperInterface $candidates;

	/**
	 * Appends the migrated decision history.
	 *
	 * @var TaskAuditMapperInterface
	 */
	private readonly TaskAuditMapperInterface $audits;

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
		$this->candidates = $stores->candidates;
		$this->audits = $stores->audits;
		$this->sequences = $stores->sequences;
		$this->config = $platform->config;
		$this->logger = $platform->logger;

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

		$this->verify();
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
		$run = new ChainMigrationRun(chain: $chain, template: $this->templateFor(chain: $chain));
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

		if (self::hasOpenStep(statuses: $statuses) === false) {
			return [TaskSequence::STATUS_TERMINATED, 'terminated'];
		}

		return [TaskSequence::STATUS_RUNNING, null];
	}//end sequenceOutcome()

	/**
	 * Whether any step of a set is still open: pending or waiting.
	 *
	 * @param string[] $statuses The step statuses.
	 *
	 * @return bool
	 */
	private static function hasOpenStep(array $statuses): bool {
		return in_array('pending', $statuses, true) === true || in_array('waiting', $statuses, true) === true;
	}//end hasOpenStep()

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
		$this->indexCandidates(task: $persisted);
		$this->auditMigration(task: $persisted, step: $step);

		if ($persisted->isInTerminalState() === true) {
			$this->auditDecision(task: $persisted, step: $step);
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
	 * Verify the migration reconciles, or STOP naming the failure.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the chain, the object and the step.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-every-in-flight-approval-survives-the-migration-at-the-same-position
	 */
	private function verify(): void {
		$steps = $this->rows(sql: 'SELECT * FROM `*PREFIX*openregister_approval_steps`');

		$enabledExpected = 0;
		foreach ($steps as $step) {
			$enabledExpected += $this->verifyStep(step: $step);
		}

		$this->verifySingleRunningSequences();
		$this->verifyEnabledCount(expected: $enabledExpected);
	}//end verify()

	/**
	 * Verify ONE step's reconciliation, or STOP naming it.
	 *
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return int One when the step was `pending` (it must be the enabled
	 *             task), zero otherwise.
	 *
	 * @throws RuntimeException Naming the chain, the object and the step.
	 */
	private function verifyStep(array $step): int {
		$task = $this->migratedTask(step: $step);
		self::assertSameOrdinal(task: $task, step: $step);
		self::assertOpenStepIsNotTerminal(task: $task, step: $step);

		if ((string)$step['status'] !== 'pending') {
			return 0;
		}

		self::assertPendingStepIsEnabled(task: $task, step: $step);

		return 1;
	}//end verifyStep()

	/**
	 * The step's place, as every reconciliation failure names it.
	 *
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return string The chain, object and step.
	 */
	private static function stepLabel(array $step): string {
		return sprintf(
			'chain %d, object %s, step %d',
			(int)$step['chain_id'],
			(string)$step['object_uuid'],
			(int)$step['id']
		);
	}//end stepLabel()

	/**
	 * The task the step was migrated onto, or STOP when none is recorded or it is gone.
	 *
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return Task The migrated task.
	 *
	 * @throws RuntimeException Naming the chain, the object and the step.
	 */
	private function migratedTask(array $step): Task {
		$taskUuid = self::migratedTaskUuid(step: $step);

		try {
			return $this->tasks->findByUuid(uuid: $taskUuid);
		} catch (Throwable $gone) {
			throw new RuntimeException(
				'Approval migration failed: migrated task ' . $taskUuid . ' for ' . self::stepLabel(step: $step)
				. ' does not exist. The migration did NOT succeed.'
			);
		}
	}//end migratedTask()

	/**
	 * The uuid of the task a step was migrated into.
	 *
	 * @param array $step The approval_steps row.
	 *
	 * @return string The recorded task uuid.
	 *
	 * @throws RuntimeException When the step records no migrated task.
	 */
	private static function migratedTaskUuid(array $step): string {
		$taskUuid = trim((string)($step['migrated_task_uuid'] ?? ''));
		if ($taskUuid === '') {
			throw new RuntimeException(
				'Approval migration failed: no migrated task recorded for ' . self::stepLabel(step: $step) . '. The migration did NOT succeed.'
			);
		}

		return $taskUuid;
	}//end migratedTaskUuid()

	/**
	 * STOP when the task does not sit at its step's ordinal.
	 *
	 * @param Task                 $task The migrated task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the task, both ordinals and the step.
	 */
	private static function assertSameOrdinal(Task $task, array $step): void {
		if ((int)$task->getSequencePosition() === (int)$step['step_order']) {
			return;
		}

		throw new RuntimeException(sprintf(
			'Approval migration failed: task %s sits at ordinal %d while its step holds %d (%s). The migration did NOT succeed.',
			trim((string)($step['migrated_task_uuid'] ?? '')),
			(int)$task->getSequencePosition(),
			(int)$step['step_order'],
			self::stepLabel(step: $step)
		));
	}//end assertSameOrdinal()

	/**
	 * STOP when a pending or waiting step maps to a terminal task.
	 *
	 * @param Task                 $task The migrated task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the step and the task.
	 */
	private static function assertOpenStepIsNotTerminal(Task $task, array $step): void {
		$status = (string)$step['status'];
		$openStep = ($status === 'pending' || $status === 'waiting');
		if ($openStep === true && $task->isInTerminalState() === true) {
			throw new RuntimeException(
				'Approval migration failed: non-terminal ' . self::stepLabel(step: $step) . ' maps to terminal task '
				. trim((string)($step['migrated_task_uuid'] ?? '')) . '. The migration did NOT succeed.'
			);
		}
	}//end assertOpenStepIsNotTerminal()

	/**
	 * STOP when a pending step's task is not the enabled one.
	 *
	 * @param Task                 $task The migrated task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the step.
	 */
	private static function assertPendingStepIsEnabled(Task $task, array $step): void {
		if ((string)$task->getState() !== Task::STATE_ENABLED) {
			throw new RuntimeException(
				'Approval migration failed: pending ' . self::stepLabel(step: $step) . ' maps to a task that is not enabled. The migration did NOT succeed.'
			);
		}
	}//end assertPendingStepIsEnabled()

	/**
	 * No (anchor, template) may hold two running sequences.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the anchor and template.
	 */
	private function verifySingleRunningSequences(): void {
		$rows = $this->rows(
			sql: 'SELECT `anchor_object_uuid`, `template_id`, COUNT(*) AS `n` FROM `*PREFIX*openregister_task_sequences`'
				. " WHERE `status` = 'running' GROUP BY `anchor_object_uuid`, `template_id` HAVING COUNT(*) > 1"
		);
		if ($rows !== []) {
			throw new RuntimeException(sprintf(
				'Approval migration failed: object %s holds %d running sequences for template %s. The migration did NOT succeed.',
				(string)$rows[0]['anchor_object_uuid'],
				(int)$rows[0]['n'],
				(string)$rows[0]['template_id']
			));
		}
	}//end verifySingleRunningSequences()

	/**
	 * The enabled migrated-task count must equal the pending step count.
	 *
	 * @param int $expected The number of steps that were `pending`.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming both counts.
	 */
	private function verifyEnabledCount(int $expected): void {
		$rows = $this->rows(
			sql: 'SELECT COUNT(*) AS `n` FROM `*PREFIX*openregister_tasks`'
				. " WHERE `legacy_step_id` IS NOT NULL AND `state` = 'enabled'"
		);
		$actual = (int)($rows[0]['n'] ?? 0);
		if ($actual !== $expected) {
			throw new RuntimeException(sprintf(
				'Approval migration failed: %d enabled migrated task(s) against %d pending step(s). The migration did NOT succeed.',
				$actual,
				$expected
			));
		}
	}//end verifyEnabledCount()

	/**
	 * The derived template for a chain row.
	 *
	 * Deterministic and identical to what the annotation compiler derives
	 * for the same (schema, chain key), so gate lookups and migrated
	 * sequences meet on one template id. Separation of duties is recorded as
	 * OFF for a chain the migration cannot see a declaration for, which is
	 * exactly the retired engine's behaviour for pure-CRUD chains.
	 *
	 * @param array<string, mixed> $chain The legacy chain row.
	 *
	 * @return array<string, mixed> The template.
	 */
	private function templateFor(array $chain): array {
		return [
			'templateId' => self::templateIdOf(chain: $chain),
			'templateVersion' => 1,
			'name' => (string)$chain['name'],
			'schemaId' => self::schemaIdOf(chain: $chain),
			'separationOfDuties' => false,
			'migratedFromChainId' => (int)$chain['id'],
			'positions' => self::templatePositions(chain: $chain),
		];
	}//end templateFor()

	/**
	 * The positions a chain declares: every declared step with a role, numbered in order.
	 *
	 * @param array $chain The legacy chain row
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function templatePositions(array $chain): array {
		$declared = json_decode((string)($chain['steps'] ?? '[]'), true);
		if (is_array($declared) === false) {
			return [];
		}

		$entries = array_filter($declared, static fn (mixed $entry): bool => self::declaresPosition(entry: $entry));
		$positions = [];
		foreach (array_values($entries) as $index => $entry) {
			$positions[] = self::positionOf(entry: $entry, order: $index + 1);
		}

		return $positions;
	}//end templatePositions()

	/**
	 * Whether a declared chain entry is a position: an entry that names a role.
	 *
	 * @param mixed $entry The declared entry
	 *
	 * @return bool
	 */
	private static function declaresPosition(mixed $entry): bool {
		return is_array($entry) === true && trim((string)($entry['role'] ?? '')) !== '';
	}//end declaresPosition()

	/**
	 * One template position from a declared entry; the entry's own order wins over its place.
	 *
	 * @param array $entry The declared entry
	 * @param int   $order Its place among the declared positions, from 1
	 *
	 * @return array<string, mixed>
	 */
	private static function positionOf(array $entry, int $order): array {
		return [
			'order' => (int)($entry['order'] ?? $order),
			'role' => trim((string)$entry['role']),
			'statusOnApprove' => ($entry['statusOnApprove'] ?? null),
			'statusOnReject' => ($entry['statusOnReject'] ?? null),
		];
	}//end positionOf()

	/**
	 * A stable uuid-shaped template id per schema (or per legacy chain without one) and chain name.
	 *
	 * @param array $chain The legacy chain row
	 *
	 * @return string
	 */
	private static function templateIdOf(array $chain): string {
		$schemaId = self::schemaIdOf(chain: $chain);
		$schemaPart = 'legacy:' . (string)$chain['id'];
		if ($schemaId !== null) {
			$schemaPart = (string)$schemaId;
		}

		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		$hash = md5(self::TEMPLATE_ID_NS . ':' . $schemaPart . ':' . (string)$chain['name']);

		return implode('-', [substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12)]);
	}//end templateIdOf()

	/**
	 * Rebuild the candidate index rows for a migrated task.
	 *
	 * @param Task $task The persisted task.
	 *
	 * @return void
	 */
	private function indexCandidates(Task $task): void {
		$rows = [];
		foreach (($task->getCandidateGroups() ?? []) as $groupId) {
			$rows[] = [
				'kind' => 'group',
				'ref' => (string)$groupId,
			];
		}

		if ($rows !== []) {
			$this->candidates->replaceForTask(taskId: (int)$task->getId(), candidates: $rows);
		}
	}//end indexCandidates()

	/**
	 * Append the audit entry recording that a step was migrated onto a task.
	 *
	 * @param Task                 $task The persisted task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 */
	private function auditMigration(Task $task, array $step): void {
		$entry = $this->auditEntry(task: $task, action: 'create');
		$entry->setActor(self::ACTOR);
		$entry->setReason(sprintf('Migrated from approval step %d.', (int)$step['id']));
		$entry->setCreated($task->getCreated());
		$this->audits->insert($entry);
	}//end auditMigration()

	/**
	 * Append the audit entry carrying a decided step's original decision.
	 *
	 * The decider is the actor when one was recorded, the migration otherwise.
	 *
	 * @param Task                 $task The persisted, terminal task.
	 * @param array<string, mixed> $step The legacy step row.
	 *
	 * @return void
	 */
	private function auditDecision(Task $task, array $step): void {
		$actor = self::ACTOR;
		if ((string)($step['decided_by'] ?? '') !== '') {
			$actor = (string)$step['decided_by'];
		}

		$entry = $this->auditEntry(task: $task, action: 'complete');
		$entry->setActor($actor);
		$entry->setReason(trim(sprintf('[migrated decision] %s', (string)($step['comment'] ?? ''))));
		$entry->setCreated($task->getCompletedAt());
		$this->audits->insert($entry);
	}//end auditDecision()

	/**
	 * An authorised group-performer audit entry for a task, before actor, reason and time.
	 *
	 * @param Task   $task   The persisted task.
	 * @param string $action The audited action.
	 *
	 * @return TaskAudit The entry.
	 */
	private function auditEntry(Task $task, string $action): TaskAudit {
		$entry = new TaskAudit();
		$entry->setTaskId((int)$task->getId());
		$entry->setAction($action);
		$entry->setStateAfter((string)$task->getState());
		$entry->setPerformerType(Task::PERFORMER_GROUP);
		$entry->setAuthorized(true);

		return $entry;
	}//end auditEntry()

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
