<?php

/**
 * OpenRegister Repair — seed the task fixtures (flow-task-entity, ADR-001).
 *
 * Installs the five seed groups from the change's design.md — Seed Data:
 * a municipal pooled permit check with NO run attached, a consultancy
 * delegated approval with enforcing expiry ON a run, a travel-agency agent
 * task with a typed checklist, and two terminal tasks (one completed
 * `approved`, one terminated by propagation naming a stopped run) — plus one
 * audit fixture per task, including one DENIED entry, so the append-only
 * denial path is covered by seed data rather than only by a test double.
 *
 * All uuids are nil placeholders and all uids obviously fake. Idempotent on
 * uuid: a fixture that exists is left exactly as it is, so a re-run (every
 * upgrade) changes nothing.
 *
 * OFF BY DEFAULT. These are demo rows; a production instance must not wake
 * up with five Dutch tasks for people who do not exist. The step runs only
 * when the app config `openregister` / `seed_demo_tasks` is true
 * (`occ config:app:set openregister seed_demo_tasks --value=true --type=boolean`),
 * which a demo instance and the test environment set and nothing else does.
 *
 * WRITES THROUGH THE MAPPERS, NOT THE SERVICE, deliberately: repair steps
 * run without a user session, and TaskService correctly refuses actor-less
 * verbs. Fixtures are not user actions. The one service invariant that
 * matters is preserved by hand: candidate JSON and the candidate INDEX rows
 * are written together.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskAudit;
use OCA\OpenRegister\Repair\Support\ApprovalTaskStores;
use OCA\OpenRegister\Repair\Support\RepairPlatform;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Seeds the five task fixture groups, idempotent on uuid.
 *
 * @psalm-suppress UnusedClass Instantiated by the NC repair framework (appinfo/info.xml).
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */
class SeedTaskFixtures implements IRepairStep {

	/**
	 * The app config key that switches the demo seed on.
	 */
	public const FLAG = 'seed_demo_tasks';

	/**
	 * The five fixture groups from design.md, Seed Data, beside this class:
	 * 1. Municipality: a pooled permit check, NO flow attached.
	 * 2. Consultancy: a delegated approval with enforcing expiry, on a run.
	 * 3. Travel agency: an agent task with a checklist.
	 * 4a. Terminal: completed with the collapse-preserved outcome.
	 * 4b. Terminal: terminated by propagation from a stopped run.
	 * A group's `taskDates` fill the task's null date fields as DateTime when the fixture is built.
	 */
	private const FIXTURES_FILE = __DIR__ . '/task-fixtures.json';

	/**
	 * Constructor.
	 *
	 * @param RepairPlatform     $platform The app config holding the opt-in flag, and failure reporting.
	 * @param ApprovalTaskStores $mappers  The task table, the candidate index rows and the append-only audit.
	 */
	public function __construct(
		private readonly RepairPlatform $platform,
		private readonly ApprovalTaskStores $mappers,
	) {

	}//end __construct()

	/**
	 * The step's name in the repair log.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	#[\Override]
	public function getName(): string {
		return 'Seed the task fixtures (flow-task-entity)';
	}//end getName()

	/**
	 * Install every fixture that does not exist yet.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->platform->config->getValueBool('openregister', self::FLAG, false) === false) {
			$output->info('Task fixtures: skipped (openregister/' . self::FLAG . ' is not enabled).');
			return;
		}

		$seeded = 0;
		foreach ($this->fixtures() as $fixture) {
			if ($this->seedOrReport(fixture: $fixture, output: $output) === true) {
				$seeded++;
			}
		}

		$output->info(sprintf('Task fixtures: %d seeded, %d already present.', $seeded, count($this->fixtures()) - $seeded));
	}//end run()

	/**
	 * Seed one fixture; a failure is reported and counts as not seeded.
	 *
	 * @param array<string, mixed> $fixture The fixture.
	 * @param IOutput              $output  The repair output.
	 *
	 * @return boolean True when inserted.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private function seedOrReport(array $fixture, IOutput $output): bool {
		try {
			return $this->seedOne(fixture: $fixture);
		} catch (Throwable $failure) {
			// A fixture must never fail an upgrade — but silence would be
			// the repair-step defect this fleet already paid for once, so
			// the skip is visible in the repair log AND the app log.
			$output->warning(sprintf('Task fixture %s failed: %s', (string)($fixture['uuid'] ?? '?'), $failure->getMessage()));
			$this->platform->logger->warning(
				'[SeedTaskFixtures] Fixture failed: ' . $failure->getMessage(),
				['uuid' => ($fixture['uuid'] ?? null)]
			);
			return false;
		}
	}//end seedOrReport()

	/**
	 * Seed one fixture, unless its uuid already exists.
	 *
	 * @param array<string, mixed> $fixture The fixture: task fields plus
	 *                                      `candidates` and `audit` sub-arrays.
	 *
	 * @return boolean True when inserted, false when already present.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private function seedOne(array $fixture): bool {
		if ($this->alreadySeeded(uuid: (string)$fixture['uuid']) === true) {
			return false;
		}

		$task = new Task();
		$task->hydrate($fixture['task']);
		$task->setUuid((string)$fixture['uuid']);
		$persisted = $this->mappers->tasks->insert($task);

		// The one-write-path invariant, preserved by hand: JSON and index
		// rows land together.
		$this->mappers->candidates->replaceForTask(taskId: (int)$persisted->getId(), candidates: self::candidateRows(task: $persisted));

		foreach (($fixture['audit'] ?? []) as $auditFixture) {
			$this->insertAudit(taskId: (int)$persisted->getId(), auditFixture: $auditFixture);
		}

		return true;
	}//end seedOne()

	/**
	 * Whether a task with the fixture's uuid already exists.
	 *
	 * @param string $uuid The fixture uuid.
	 *
	 * @return boolean True when present.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private function alreadySeeded(string $uuid): bool {
		try {
			$this->mappers->tasks->findByUuid(uuid: $uuid);

			return true;
		} catch (DoesNotExistException) {
			// Absent: seed it.
			return false;
		}
	}//end alreadySeeded()

	/**
	 * The candidate index rows of a persisted task: its users, its groups, then its role.
	 *
	 * @param Task $task The persisted task.
	 *
	 * @return array<int, array{kind: string, ref: string}> The index rows.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private static function candidateRows(Task $task): array {
		$role = [];
		if (trim((string)$task->getCandidateRole()) !== '') {
			$role = [self::candidateRefs(kind: 'role', refs: [$task->getCandidateRole()])[0]];
		}

		return array_merge(
			self::candidateRefs(kind: 'user', refs: ($task->getCandidateUsers() ?? [])),
			self::candidateRefs(kind: 'group', refs: ($task->getCandidateGroups() ?? [])),
			$role
		);
	}//end candidateRows()

	/**
	 * Index rows of one kind.
	 *
	 * @param string            $kind The candidate kind: user, group or role.
	 * @param array<int, mixed> $refs The candidate references.
	 *
	 * @return array<int, array{kind: string, ref: string}> The index rows.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private static function candidateRefs(string $kind, array $refs): array {
		$rows = [];
		foreach ($refs as $ref) {
			$rows[] = [
				'kind' => $kind,
				'ref' => (string)$ref,
			];
		}

		return $rows;
	}//end candidateRefs()

	/**
	 * Insert one audit row for a seeded task.
	 *
	 * @param int                  $taskId       The seeded task's id.
	 * @param array<string, mixed> $auditFixture The audit fixture.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private function insertAudit(int $taskId, array $auditFixture): void {
		$entry = new TaskAudit();
		$entry->setTaskId($taskId);
		$entry->setAction((string)$auditFixture['action']);
		$entry->setStateAfter($auditFixture['stateAfter'] ?? null);
		$entry->setActor($auditFixture['actor'] ?? null);
		$entry->setPerformerType($auditFixture['performerType'] ?? null);
		$entry->setOnBehalfOf($auditFixture['onBehalfOf'] ?? null);
		$entry->setMandate($auditFixture['mandate'] ?? null);
		$entry->setReason($auditFixture['reason'] ?? null);
		$entry->setAuthorized((bool)($auditFixture['authorized'] ?? true));
		$this->mappers->audits->insert($entry);
	}//end insertAudit()


	/**
	 * The five fixture groups from design.md, Seed Data, read from FIXTURES_FILE.
	 *
	 * @return array<int, array<string, mixed>> The fixtures.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 */
	private function fixtures(): array {
		$groups = json_decode((string) file_get_contents(self::FIXTURES_FILE), true, 16, JSON_THROW_ON_ERROR);

		return array_map(self::withDates(...), $groups);
	}//end fixtures()

	/**
	 * One fixture group with its `taskDates` turned into DateTime task fields.
	 *
	 * @param array<string, mixed> $group The group as stored.
	 *
	 * @return array<string, mixed> The fixture: uuid, task and audit.
	 */
	private static function withDates(array $group): array {
		$task = $group['task'];
		foreach (($group['taskDates'] ?? []) as $field => $value) {
			$task[$field] = new DateTime($value);
		}

		return ['uuid' => $group['uuid'], 'task' => $task, 'audit' => $group['audit']];
	}//end withDates()
}//end class
