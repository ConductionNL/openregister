<?php

/**
 * Moving a run in flight from one version of its flow to another.
 *
 * 🔴 NEVER AUTOMATIC, AND THAT IS THE POINT (D-1). `flow-definition-versioning`
 * forbids re-pointing a run because a silent move is the failure it exists to
 * stop: a run that walked one graph and finished under another is a process
 * nobody can read back afterwards. Publishing a new version still moves
 * nothing. This is the deliberate exception, performed by a named person with a
 * reason, validated first, and refused when the run has nowhere to land.
 *
 * 🔴 THE MARKING IS THE CONTRACT (D-2). A run IS its marking. Validation asks,
 * for every place holding a token, whether the target has a node of the same
 * kind under the same id or under the mapping. Same id and kind needs no
 * mapping; a rename needs one; a removed node fails unless it is mapped to a
 * successor. Nothing else about the graph matters to the run, so nothing else
 * is compared: a target that rewrote every edge but kept the nodes a token sits
 * on is a target this run can move to.
 *
 * 🔑 THE VALIDATOR IS ONE METHOD AND SERVES BOTH ANSWERS (D-3). `dryRun` runs
 * the same code the apply does, so what a UI shows before an administrator
 * commits cannot disagree with what happens when they do. Two validators is how
 * a preview promises a migration the write then refuses.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunFilter;
use OCA\OpenRegister\Db\FlowRunListing;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunSubjectScope;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Validate and apply a run's move to another version of its flow.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The act spans the run, the
 *  versions, the graph and the timers bound to the nodes it moves, and those
 *  are four collaborators. Splitting it would put the order of writes in more
 *  than one file, which is the property that has to stay readable in one place.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class FlowRunMigrationService implements FlowRunMigrationServiceInterface {

	/**
	 * What a migration is called in the run log and on a superseded timer.
	 *
	 * ONE literal, used by both, because a reader correlating a timer with the
	 * log entry that caused it has to be able to match on something.
	 *
	 * @var string
	 */
	public const LOG_ENTRY = 'migrated';

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface    $runs      The run store.
	 * @param FlowRunMigrationValidator $validator Whether a run fits the target version.
	 * @param FlowRunMigrationTimers    $timers    Open timers of a run, and their supersession.
	 * @param LoggerInterface           $logger    The logger.
	 * @param TaskMapperInterface|null  $tasks     The open tasks a run raised, re-pointed at the node they moved to.
	 * @param FlowStreamMapperInterface|null $streams The run's streams, moved to the place their node moved to.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly FlowRunMigrationValidator $validator,
		private readonly FlowRunMigrationTimers $timers,
		private readonly LoggerInterface $logger,
		private readonly ?TaskMapperInterface $tasks = null,
		private readonly ?FlowStreamMapperInterface $streams = null,
	) {
	}//end __construct()

	/**
	 * Whether this run's marking fits the target, and where it would land.
	 *
	 * Delegated to {@see FlowRunMigrationValidator}, and kept here because the
	 * migrate endpoint's own validate action and the two bulk paths below all
	 * ask the question through this service.
	 *
	 * @param FlowRun          $run       The run.
	 * @param FlowRunMigration $migration The version asked for and the node mapping onto it.
	 *
	 * @return array{ok: bool, marking: array<string, int>, unmapped: array<int, string>, reason: string}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function validate(FlowRun $run, FlowRunMigration $migration): array {
		return $this->validator->validate(run: $run, migration: $migration);
	}//end validate()

	/**
	 * Move one run to another version.
	 *
	 * @param string                 $runUuid The run.
	 * @param FlowRunMigrationTarget $target  The version to move onto, why, who asked and the node mapping.
	 *
	 * @return array{migrated: bool, dryRun: bool, run: string, from: int|null, to: int,
	 *         marking: array<string, int>, unmapped: array<int, string>, reason: string}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	#[\Override]
	public function migrate(string $runUuid, FlowRunMigrationTarget $target): array {
		return $this->perform(migration: $target->forRun(runUuid: $runUuid, dryRun: false));
	}//end migrate()

	/**
	 * Say what moving one run to another version would do, writing nothing.
	 *
	 * 🔑 THE SAME VALIDATOR SERVES BOTH ANSWERS (D-3). This runs the code the
	 * apply runs, so what a UI shows before an administrator commits cannot
	 * disagree with what happens when they do. It is a separate entry point
	 * rather than `migrate(..., dryRun: true)` because a preview and a write
	 * are two acts, and the flag that told them apart was the argument most
	 * easily lost between the endpoint and here.
	 *
	 * @param string                 $runUuid The run.
	 * @param FlowRunMigrationTarget $target  The version to move onto, why, who asked and the node mapping.
	 *
	 * @return array{migrated: bool, dryRun: bool, run: string, from: int|null, to: int,
	 *         marking: array<string, int>, unmapped: array<int, string>, reason: string}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	#[\Override]
	public function preview(string $runUuid, FlowRunMigrationTarget $target): array {
		return $this->perform(migration: $target->forRun(runUuid: $runUuid, dryRun: true));
	}//end preview()

	/**
	 * The shared body of {@see self::migrate()} and {@see self::preview()}.
	 *
	 * @param FlowRunMigration $migration The run, target, reason, actor, mapping and dry-run choice.
	 *
	 * @return array{migrated: bool, dryRun: bool, run: string, from: int|null, to: int,
	 *         marking: array<string, int>, unmapped: array<int, string>, reason: string}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function perform(FlowRunMigration $migration): array {
		$dryRun = $migration->isDryRun();
		if ($migration->reason === '' && $dryRun === false) {
			return $this->refusal(
				migration: $migration,
				reason: 'Say why this run is being moved to another version. The reason is kept on the run.',
			);
		}

		$run = $this->findRun(runUuid: $migration->runUuid);
		if ($run === null) {
			return $this->refusal(migration: $migration, reason: 'That run could not be found, so nothing was migrated.');
		}

		$verdict = $this->validate(run: $run, migration: $migration);

		return $this->actOnVerdict(move: new FlowRunMigrationRun(run: $run, migration: $migration), verdict: $verdict);
	}//end perform()

	/**
	 * The run with this uuid, or null when it cannot be read.
	 *
	 * @param string $runUuid The run's uuid.
	 *
	 * @return FlowRun|null The run, or null.
	 */
	private function findRun(string $runUuid): ?FlowRun {
		try {
			return $this->runs->findByUuid(uuid: $runUuid);
		} catch (Throwable $e) {
			return null;
		}
	}//end findRun()

	/**
	 * Answer a refused verdict or a dry run without writing; otherwise apply the move.
	 *
	 * @param FlowRunMigrationRun  $move    The run being moved, its request and the version it was on.
	 * @param array<string, mixed> $verdict What validate() decided.
	 *
	 * @return array<string, mixed> The answer.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function actOnVerdict(FlowRunMigrationRun $move, array $verdict): array {
		$migration = $move->migration;
		if ($verdict['ok'] === false) {
			return $this->refusedAnswer(move: $move, verdict: $verdict);
		}

		// 🔑 THE DRY RUN RETURNS BEFORE THE FIRST WRITE, not after a rollback.
		// A preview that wrote and undid would take the run lock, touch the
		// log, and show up in an audit trail as a migration that happened.
		if ($migration->isDryRun() === true) {
			return $this->answer(migration: $migration, fields: ['from' => $move->from, 'dryRun' => true, 'marking' => $verdict['marking']]);
		}

		$this->apply(move: $move, marking: $verdict['marking']);

		return $this->answer(
			migration: $migration,
			fields: ['from' => $move->from, 'migrated' => true, 'marking' => $verdict['marking'], 'reason' => $migration->reason]
		);
	}//end actOnVerdict()

	/**
	 * The answer to a migration that validate() refused: the version it came
	 * from, whether it was a dry run, the unmapped nodes and why.
	 *
	 * @param FlowRunMigrationRun  $move    The migration and the version it comes from.
	 * @param array<string, mixed> $verdict What validate() decided.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function refusedAnswer(FlowRunMigrationRun $move, array $verdict): array {
		return $this->answer(
			migration: $move->migration,
			fields: ['from' => $move->from, 'dryRun' => $move->migration->isDryRun(), 'unmapped' => $verdict['unmapped'], 'reason' => $verdict['reason']]
		);
	}//end refusedAnswer()

	/**
	 * Write the migration: the run's version, marking and log, then its timers.
	 *
	 * @param FlowRunMigrationRun $move    The run, as read, and the migration being applied.
	 * @param array<string, int>  $marking The validated marking on the target version.
	 *
	 * @return void
	 */
	private function apply(FlowRunMigrationRun $move, array $marking): void {
		$run       = $move->run;
		$migration = $move->migration;
		$log       = $this->appendLog(run: $run, migration: $migration);
		$run->setFlowVersion($migration->targetVersion);
		$run->setMarking($marking);
		$this->moveWaitingState(run: $run, mapping: $migration->mapping());
		$run->setLog($log);
		$this->runs->update($run);

		// AFTER the run is written, deliberately. A timer superseded against a
		// run that then failed to save would point at a node the run is not on.
		$moved = $this->supersedeTimers(migration: $migration);
		$retargeted = $this->retargetTasks(migration: $migration);
		$retargeted += $this->moveStreams(migration: $migration);

		$this->logApplied(move: $move, timersSuperseded: $moved);
		$this->logRetargeted(migration: $migration, retargeted: $retargeted);
	}//end apply()

	/**
	 * Log an applied migration and how many timers it superseded.
	 *
	 * @param FlowRunMigrationRun $move             The run and the migration applied.
	 * @param int                 $timersSuperseded How many timers were superseded.
	 *
	 * @return void
	 */
	private function logApplied(FlowRunMigrationRun $move, int $timersSuperseded): void {
		$migration = $move->migration;
		$this->logger->info(
			message: '[FlowRunMigrationService] run ' . $migration->runUuid . ' migrated from version '
				. (string)$move->from . ' to ' . $migration->targetVersion . ' by ' . $migration->actor,
			context: ['file' => __FILE__, 'line' => __LINE__, 'timersSuperseded' => $timersSuperseded]
		);
	}//end logApplied()

	/**
	 * Log how many open tasks and streams moved with an applied migration, when any did.
	 *
	 * @param FlowRunMigration $migration  The migration applied.
	 * @param int              $retargeted How many open tasks and streams moved to a renamed node.
	 *
	 * @return void
	 */
	private function logRetargeted(FlowRunMigration $migration, int $retargeted): void {
		if ($retargeted > 0) {
			$this->logger->info(
				message: '[FlowRunMigrationService] run ' . $migration->runUuid . ': ' . $retargeted
					. ' open task(s) and stream(s) moved to the renamed node(s)',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end logRetargeted()

	/**
	 * One migration answer: the defaults of a migration that did not happen, overridden by `$fields`.
	 *
	 * The run's version before (`from`) is among `$fields` once the run was read.
	 *
	 * @param FlowRunMigration     $migration The migration asked for.
	 * @param array<string, mixed> $fields    The keys that differ from the defaults.
	 *
	 * @return array{migrated: bool, dryRun: bool, run: string, from: int|null, to: int,
	 *         marking: array<string, int>, unmapped: array<int, string>, reason: string}
	 */
	private function answer(FlowRunMigration $migration, array $fields): array {
		$defaults = [
			'migrated' => false,
			'dryRun' => false,
			'run' => $migration->runUuid,
			'from' => null,
			'to' => $migration->targetVersion,
			'marking' => [],
			'unmapped' => [],
			'reason' => '',
		];

		return array_replace($defaults, $fields);
	}//end answer()

	/**
	 * Move every run pinned to one version onto another, reporting per run.
	 *
	 * 🔴 A RUN THAT CANNOT MOVE IS SKIPPED AND NAMED, NOT DROPPED. A bulk
	 * migration that reported only a count would leave an administrator
	 * believing every run moved, and the ones that did not are exactly the ones
	 * somebody has to go and look at.
	 *
	 * @param VersionRunsMigration $request The flow, the version to move off, the target and the batch bound.
	 *
	 * @return array{migrated: int, skipped: int, results: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-runs-can-be-migrated-in-bulk-per-version
	 */
	#[\Override]
	public function migrateRunsOfVersion(VersionRunsMigration $request): array {
		$listing = new FlowRunListing(filter: new FlowRunFilter(flowId: $request->flowId), limit: $request->limit);
		$results = array_map(
			fn (FlowRun $run): array => $this->migrate(runUuid: (string)$run->getUuid(), target: $request->target),
			$this->runsOnVersion(listing: $listing, version: $request->sourceVersion)
		);
		$migrated = count(array_filter($results, static fn (array $outcome): bool => $outcome['migrated'] === true));

		return ['migrated' => $migrated, 'skipped' => (count($results) - $migrated), 'results' => $results];
	}//end migrateRunsOfVersion()

	/**
	 * The seam a consuming app calls: move the live runs of one subject, or say why not.
	 *
	 * 🔴 `migrated: true` WITH NO RUN IN FLIGHT IS THE CORRECT ANSWER, AND IT IS
	 * THE ONE THING A CALLER MUST NOT READ AS A FAILURE. dossiq's
	 * `case-type-rebind` asks this before it rewrites a case's blueprint, and it
	 * stops the whole rebind when the engine refuses. A case with no live run
	 * has nothing that could disagree with the rebind, so refusing it would
	 * block a correction on a case where there was never a problem. `migrated`
	 * therefore means "the run side is consistent with what you are about to
	 * do", and it is FALSE only when there is a run that could not be moved.
	 *
	 * 🔴 IT DOES NOT MOVE A RUN TO A DIFFERENT FLOW. This change is
	 * version-to-version within one flow, because the marking is the contract
	 * and two unrelated flows share no node ids to map. A consumer rebinding
	 * across case types, where the target has its OWN flow, gets `migrated:
	 * false` naming that: the run walks a process the target does not have, and
	 * moving it silently is exactly the write nobody could read back.
	 *
	 * @param SubjectRunsMigration $request The subject, the target reference and who asked.
	 *
	 * @return array{migrated: bool, reason: string, runs: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function migrateSubjectRuns(SubjectRunsMigration $request): array {
		$live = $this->liveRunsOf(subjectUuid: $request->subjectUuid);
		$refused = self::subjectRefusal(live: $live, targetDefinitionRef: $request->targetDefinitionRef);
		if ($refused !== null) {
			return $refused;
		}

		$outcomes = array_map(
			fn (FlowRun $run): array => $this->migrate(runUuid: (string)$run->getUuid(), target: $request->target()),
			($live ?? [])
		);

		return self::subjectOutcome(outcomes: $outcomes, targetDefinitionRef: $request->targetDefinitionRef);
	}//end migrateSubjectRuns()

	/**
	 * The answer for a subject whose runs are not moved one by one, or null when they are.
	 *
	 * @param array<int, FlowRun>|null $live                The live runs, or null when unreadable.
	 * @param string                   $targetDefinitionRef The target version, as a number, or a flow uuid.
	 *
	 * @return array{migrated: bool, reason: string, runs: array<int, array<string, mixed>>}|null The answer.
	 */
	private static function subjectRefusal(?array $live, string $targetDefinitionRef): ?array {
		if ($live === null) {
			// An unreadable run store is NOT "no runs". Saying so lets the
			// caller stop rather than proceed on an answer nobody checked.
			return ['migrated' => false, 'reason' => 'The flow runs of this object could not be read, so nothing was migrated.', 'runs' => []];
		}

		return self::liveRunsRefusal(live: $live, targetDefinitionRef: $targetDefinitionRef);
	}//end subjectRefusal()

	/**
	 * Why the readable live runs of a subject are not migrated, or null when they are.
	 *
	 * @param array<int, FlowRun> $live                The subject's live runs.
	 * @param string              $targetDefinitionRef The requested target.
	 *
	 * @return array<string, mixed>|null The answer, or null to proceed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private static function liveRunsRefusal(array $live, string $targetDefinitionRef): ?array {
		if ($live === []) {
			return ['migrated' => true, 'reason' => 'This object has no flow run in progress, so there was nothing to migrate.', 'runs' => []];
		}

		// A version NUMBER is the only reference this change can act on.
		// Anything else names another flow, and this does not move a run
		// between flows.
		if (ctype_digit($targetDefinitionRef) === false) {
			return ['migrated' => false, 'reason' => self::otherFlowReason(count: count($live)), 'runs' => []];
		}

		return null;
	}//end liveRunsRefusal()

	/**
	 * Why runs on a subject are not moved onto another flow.
	 *
	 * @param int $count How many runs are in progress.
	 *
	 * @return string The reason.
	 */
	private static function otherFlowReason(int $count): string {
		$livePlural = 's';
		if ($count === 1) {
			$livePlural = '';
		}

		return 'This object has ' . $count . ' flow run'
			. $livePlural . ' in progress on a different process. '
			. 'A run is moved between VERSIONS of one flow, never between flows, because two flows '
			. 'share no steps to map a token onto. Finish or stop the run first.';
	}//end otherFlowReason()

	/**
	 * The subject's answer once each of its runs has been asked to move.
	 *
	 * @param array<int, array<string, mixed>> $outcomes            One outcome per run.
	 * @param string                           $targetDefinitionRef The target version, as given.
	 *
	 * @return array{migrated: bool, reason: string, runs: array<int, array<string, mixed>>} The answer.
	 */
	private static function subjectOutcome(array $outcomes, string $targetDefinitionRef): array {
		$allMoved = (in_array(false, array_column($outcomes, 'migrated'), true) === false);
		$outcomeReason = ($outcomes[0]['reason'] ?? 'A run of this object could not be moved.');
		if ($allMoved === true) {
			$outcomeReason = 'Every run of this object moved to version ' . $targetDefinitionRef . '.';
		}

		return ['migrated' => $allMoved, 'reason' => $outcomeReason, 'runs' => $outcomes];
	}//end subjectOutcome()

	/**
	 * The runs still in progress on one object, or null when they cannot be read.
	 *
	 * Null and the empty array are DIFFERENT answers and the caller acts on
	 * each differently: no runs means there is nothing to migrate, while an
	 * unreadable store means nobody knows.
	 *
	 * @param string $subjectUuid The object the runs are about.
	 *
	 * @return array<int, FlowRun>|null The live runs, or null.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function liveRunsOf(string $subjectUuid): ?array {
		$live = [];

		try {
			foreach ($this->runs->findActive(scope: new FlowRunSubjectScope(subject: $subjectUuid)) as $run) {
				if ($run instanceof FlowRun === true) {
					$live[] = $run;
				}
			}
		} catch (Throwable $e) {
			return null;
		}

		return $live;
	}//end liveRunsOf()

	/**
	 * The runs still pinned to one version, bounded.
	 *
	 * @param FlowRunListing $listing The flow's runs, with the batch bound.
	 * @param int            $version The version.
	 *
	 * @return array<int, FlowRun> The runs.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function runsOnVersion(FlowRunListing $listing, int $version): array {
		$everyone = new FlowRunViewer(requesterUid: null, ownedFlowIds: []);

		return array_values(
			array_filter(
				$this->runs->findAllRuns(listing: $listing, viewer: $everyone),
				static fn (mixed $run): bool => self::migratableOn(run: $run, version: $version)
			)
		);
	}//end runsOnVersion()

	/**
	 * Whether a listed row is a run on this version in a status a migration may move.
	 *
	 * @param mixed $run     A row of the listing.
	 * @param int   $version The version the runs must be on.
	 *
	 * @return bool
	 */
	private static function migratableOn(mixed $run, int $version): bool {
		return $run instanceof FlowRun
			&& (int)$run->getFlowVersion() === $version
			&& in_array((string)$run->getStatus(), FlowRunMigrationValidator::MIGRATABLE_STATUSES, true) === true;
	}//end migratableOn()

	/**
	 * The run log with a `migrated` entry appended.
	 *
	 * Both versions, the mapping, the reason and the actor, because "the
	 * version changed" with nothing beside it sends the next person digging
	 * through the version table to work out what it used to walk.
	 *
	 * @param FlowRun          $run       The run, still on the version it leaves.
	 * @param FlowRunMigration $migration The version it joins, mapping, reason and actor.
	 *
	 * @return array<int, array<string, mixed>> The log.
	 */
	private function appendLog(FlowRun $run, FlowRunMigration $migration): array {
		$log = ($run->getLog() ?? []);
		if (is_array($log) === false) {
			$log = [];
		}

		$log[] = self::logEntry(run: $run, migration: $migration);

		return $log;
	}//end appendLog()

	/**
	 * The `migrated` log entry: both versions, the mapping, the reason, the actor and the moment.
	 *
	 * @param FlowRun          $run       The run, still on the version it leaves.
	 * @param FlowRunMigration $migration The version it joins, mapping, reason and actor.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private static function logEntry(FlowRun $run, FlowRunMigration $migration): array {
		return [
			'type' => self::LOG_ENTRY,
			'fromVersion' => $run->getFlowVersion(),
			'toVersion' => $migration->targetVersion,
			'mapping' => $migration->mapping(),
			'reason' => $migration->reason,
			'actor' => $migration->actor,
			'at' => (new DateTime())->format('Y-m-d\TH:i:sP'),
		];
	}//end logEntry()

	/**
	 * Supersede the open timers whose node moved under the mapping (D-4).
	 *
	 * 🔑 ONLY THE ONES WHOSE NODE CHANGED. A timer on a node the target kept
	 * under the same id is measuring the same wait against the same deadline,
	 * and re-arming it would restart a clock the applicant is already counting.
	 * Elapsed time is kept either way: `supersede()` re-arms from the anchoring
	 * event, not from now.
	 *
	 * @param FlowRunMigration $migration The run, node mapping and actor.
	 *
	 * @return int How many were superseded.
	 */
	private function supersedeTimers(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === []) {
			return 0;
		}

		$moved = 0;
		foreach ($this->timers->timers->findOpenByRun(runUuid: $migration->runUuid) as $timer) {
			if (self::nodeMoved(timer: $timer, mapping: $mapping) === true && $this->supersede(timer: $timer, migration: $migration) === true) {
				$moved++;
			}
		}

		return $moved;
	}//end supersedeTimers()

	/**
	 * Move what waits at a place along with its token: the items held there and the node's resume state.
	 *
	 * The marking says where the tokens are; `placeItems` holds the items each
	 * place carries and `context.resumeState` what a parked node needs to
	 * resume (the task it asked, when, with which budget). Both are keyed by
	 * place, so a renamed node left them under its old name and the resumed run
	 * found nothing at the new one: it stayed suspended after its task was done.
	 *
	 * @param FlowRun               $run     The run being moved.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function moveWaitingState(FlowRun $run, array $mapping): void {
		if ($mapping === []) {
			return;
		}

		$placeItems = $run->getPlaceItems();
		if (is_array($placeItems) === true) {
			$run->setPlaceItems(self::rekeyed(byPlace: $placeItems, mapping: $mapping));
		}

		$context = $run->getContext();
		if (is_array($context) === true && is_array($context['resumeState'] ?? null) === true) {
			$context['resumeState'] = self::rekeyed(byPlace: $context['resumeState'], mapping: $mapping);
			$run->setContext($context);
		}
	}//end moveWaitingState()

	/**
	 * A by-place map with each mapped node's key renamed, a join place's edge suffix kept.
	 *
	 * @param array<string, mixed>  $byPlace Values keyed by place.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return array<string, mixed> The same values under their new places.
	 */
	private static function rekeyed(array $byPlace, array $mapping): array {
		$moved = [];
		foreach ($byPlace as $place => $value) {
			[$nodeId, $suffix] = self::splitPlace(place: (string)$place);
			$target = (string)($mapping[$nodeId] ?? $nodeId);
			$moved[explode(FlowGraph::PLACE_JOIN, $target, 2)[0] . $suffix] = $value;
		}

		return $moved;
	}//end rekeyed()

	/**
	 * A place split into its node id and a join place's edge suffix ('' when it is no join place).
	 *
	 * @param string $place The place.
	 *
	 * @return array{0: string, 1: string} [nodeId, suffix]
	 */
	private static function splitPlace(string $place): array {
		$joinAt = strpos($place, FlowGraph::PLACE_JOIN);
		if ($joinAt === false) {
			return [$place, ''];
		}

		return [substr($place, 0, $joinAt), substr($place, $joinAt)];
	}//end splitPlace()

	/**
	 * Move the run's live streams to the place their node moved to.
	 *
	 * A completed task finds the stream to wake by the place it stands on;
	 * on a renamed node it found none and the run did not continue. Logged,
	 * not fatal, for the same reason as the timers and tasks.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 *
	 * @return int How many streams were moved.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function moveStreams(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === [] || $this->streams === null) {
			return 0;
		}

		$moved = 0;
		foreach ($this->streams->findByRun(runUuid: $migration->runUuid) as $stream) {
			$moved += $this->moveStream(migration: $migration, stream: $stream);
		}

		return $moved;
	}//end moveStreams()

	/**
	 * Move one live stream to the place its node moved to; a terminal or unplaced stream stays.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 * @param FlowStream       $stream    One of the run's streams.
	 *
	 * @return int 1 when the stream was moved, else 0.
	 */
	private function moveStream(FlowRunMigration $migration, FlowStream $stream): int {
		$place  = (string)$stream->getPlace();
		$target = self::streamTarget(stream: $stream, mapping: $migration->mapping());
		if ($this->streams === null || $target === null) {
			return 0;
		}

		return $this->movedOrNot(
			write: function () use ($stream, $target): void {
				$stream->setPlace($target);
				$this->streams->update($stream);
			},
			message: 'a stream of migrated run ' . $migration->runUuid . ' still stands on ' . $place
		);
	}//end moveStream()

	/**
	 * Run the write that moves a stream or task: 1 when it succeeds, else
	 * the failure logged and 0.
	 *
	 * @param callable(): void $write   The write that moves it.
	 * @param string           $message What stays behind, and where, should the write fail.
	 *
	 * @return int 1 when moved, else 0.
	 */
	private function movedOrNot(callable $write, string $message): int {
		try {
			$write();
			return 1;
		} catch (Throwable $e) {
			return $this->notMoved(message: $message, error: $e);
		}
	}//end movedOrNot()

	/**
	 * Log a stream or task that could not follow its node, and count it as not moved.
	 *
	 * Logged, not fatal: the run has already moved.
	 *
	 * @param string    $message What stayed behind, and where.
	 * @param Throwable $error   Why it could not be moved.
	 *
	 * @return int Always 0: nothing was moved.
	 */
	private function notMoved(string $message, Throwable $error): int {
		$this->logger->error(
			message: '[FlowRunMigrationService] ' . $message . ': ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $error]
		);
		return 0;
	}//end notMoved()

	/**
	 * The place a live stream moves to; null for a terminal or unplaced stream, or one the mapping leaves where it is.
	 *
	 * @param FlowStream            $stream  One of the run's streams.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return string|null The new place, or null when the stream stays.
	 */
	private static function streamTarget(FlowStream $stream, array $mapping): ?string {
		$place = (string)$stream->getPlace();
		if ($stream->isTerminal() === true || $place === '') {
			return null;
		}

		$target = (string)array_key_first(self::rekeyed(byPlace: [$place => true], mapping: $mapping));
		if ($target === $place) {
			return null;
		}

		return $target;
	}//end streamTarget()

	/**
	 * Point the run's open tasks at the node the mapping moved them to.
	 *
	 * A task names the step that raised it, and its form and its completion
	 * are resolved against the run's graph by that name. Left on the old name,
	 * a task whose step was renamed cannot be completed on the target version
	 * ("Version 2 has no step ..."), so the run parks for good. Like the
	 * timers, a task that cannot be re-pointed is logged, not fatal: the run
	 * has already moved.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 *
	 * @return int How many tasks were re-pointed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function retargetTasks(FlowRunMigration $migration): int {
		$mapping = $migration->mapping();
		if ($mapping === [] || $this->tasks === null) {
			return 0;
		}

		$retargeted = 0;
		foreach ($this->tasks->findOpenByRunUuid(runUuid: $migration->runUuid) as $task) {
			$retargeted += $this->retargetTask(migration: $migration, task: $task);
		}

		return $retargeted;
	}//end retargetTasks()

	/**
	 * Point one open task at the step the mapping moved its node to; a task on an unmoved node stays.
	 *
	 * @param FlowRunMigration $migration The run and the node mapping.
	 * @param Task             $task      One of the run's open tasks.
	 *
	 * @return int 1 when the task was re-pointed, else 0.
	 */
	private function retargetTask(FlowRunMigration $migration, Task $task): int {
		$target = self::mappedStep(nodeId: trim((string)$task->getNodeId()), mapping: $migration->mapping());
		if ($this->tasks === null || $target === '') {
			return 0;
		}

		return $this->movedOrNot(
			write: function () use ($task, $target): void {
				$task->setNodeId($target);
				$this->tasks->update($task);
			},
			message: 'task ' . (string)$task->getUuid() . ' of migrated run ' . $migration->runUuid . ' still names its old step'
		);
	}//end retargetTask()

	/**
	 * The step a mapping moves a node to, without a join place's edge suffix; '' when it does not move it.
	 *
	 * @param string                $nodeId  The task's step.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return string The new step, or '' when the mapping leaves the node where it is.
	 */
	private static function mappedStep(string $nodeId, array $mapping): string {
		if ($nodeId === '' || array_key_exists($nodeId, $mapping) === false) {
			return '';
		}

		$target = explode(FlowGraph::PLACE_JOIN, (string)$mapping[$nodeId], 2)[0];
		if ($target === $nodeId) {
			return '';
		}

		return $target;
	}//end mappedStep()

	/**
	 * Whether a timer's node is one the mapping moves.
	 *
	 * @param FlowTimer             $timer   The open timer.
	 * @param array<string, string> $mapping Old node id to new node id.
	 *
	 * @return boolean True when the timer's node is mapped.
	 */
	private static function nodeMoved(FlowTimer $timer, array $mapping): bool {
		$nodeId = trim((string)$timer->getNodeId());

		return $nodeId !== '' && array_key_exists($nodeId, $mapping) === true;
	}//end nodeMoved()

	/**
	 * Supersede one timer, logging rather than failing when it cannot be.
	 *
	 * NOT fatal to the migration, and said out loud. The run has already
	 * moved; refusing here would leave it on the target version with the
	 * caller told it failed, which is the one state nobody can act on.
	 *
	 * @param FlowTimer        $timer     The open timer.
	 * @param FlowRunMigration $migration The run and actor.
	 *
	 * @return boolean True when superseded.
	 */
	private function supersede(FlowTimer $timer, FlowRunMigration $migration): bool {
		$uuid = (string)$timer->getUuid();
		try {
			$this->timers->timerService->supersede(
				move: new TimerAnchorMove(uuid: $uuid, anchorEventAt: new DateTime()),
				change: new TimerChange(reason: self::LOG_ENTRY, actor: $migration->actor)
			);
		} catch (Throwable $e) {
			return $this->notSuperseded(message: 'run ' . $migration->runUuid . ' migrated, but timer ' . $uuid, error: $e);
		}

		return true;
	}//end supersede()

	/**
	 * Log a timer that could not be superseded, and count it as not
	 * superseded. Logged, not fatal: the run has already moved.
	 *
	 * @param string    $message Which run and which timer.
	 * @param Throwable $error   Why it could not be superseded.
	 *
	 * @return boolean Always false.
	 */
	private function notSuperseded(string $message, Throwable $error): bool {
		$this->logger->error(
			message: '[FlowRunMigrationService] ' . $message . ' could not be superseded: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return false;
	}//end notSuperseded()

	/**
	 * A refusal shaped like every other answer.
	 *
	 * @param FlowRunMigration $migration The run and the version asked for.
	 * @param string           $reason    Why not.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function refusal(FlowRunMigration $migration, string $reason): array {
		return $this->answer(migration: $migration, fields: ['reason' => $reason]);
	}//end refusal()
}//end class
