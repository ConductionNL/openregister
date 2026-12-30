<?php

/**
 * Storage for parallel streams: place claims, stream rows, per-place items, a
 * durable firing count, and branch identity on step rows.
 *
 * All additions are additive and the old code reads none of them: a null
 * `stream_id` is the single implicit stream and `sequence` keeps its old
 * meaning for every back-filled row, so reverting the app code restores the
 * previous behaviour with the new columns inert. Dropping them is a separate,
 * optional migration and MUST NOT be part of the rollback path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use DateTime;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Schema\ITable;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `openregister_flow_claims`, `openregister_flow_streams`, the run and
 * step columns, and back-fills streams for in-flight runs.
 */
class Version1Date20260901120000 extends SimpleMigrationStep {

	private const CLAIMS = 'openregister_flow_claims';

	private const STREAMS = 'openregister_flow_streams';

	private const RUNS = 'openregister_flow_runs';

	/**
	 * The back-fill's closing report: in-flight runs given streams, then step rows stamped.
	 */
	private const BACK_FILL_SUMMARY = 'flow-parallel-streams back-fill: %d in-flight run(s) given streams, %d step row(s) stamped with the root path. '
		. 'Pre-upgrade runs carry place-name ordinals, not declaration ordinals, and are not ordinal-comparable with runs started after this upgrade.';

	/**
	 * Parameter types of the stream columns that are not plain strings.
	 */
	private const STREAM_TYPES = [
		'parent_stream_id' => IQueryBuilder::PARAM_NULL,
		'resume_at'        => IQueryBuilder::PARAM_DATETIME_MUTABLE,
		'next_sequence'    => IQueryBuilder::PARAM_INT,
		'created'          => IQueryBuilder::PARAM_DATETIME_MUTABLE,
		'updated'          => IQueryBuilder::PARAM_DATETIME_MUTABLE,
	];

	private const STEPS = 'openregister_flow_steps';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection, for the back-fill.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {

	}//end __construct()

	/**
	 * Create the two tables and add the four columns.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper|null The updated schema, or null when nothing changed.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// Every step is idempotent; the schema is handed back whether or not one changed it.
		$schema = $schemaClosure();
		$this->createClaims(schema: $schema, output: $output);
		$this->createStreams(schema: $schema, output: $output);
		$this->addRunColumns(schema: $schema);
		$this->addStepColumns(schema: $schema);

		return $schema;
	}//end changeSchema()

	/**
	 * Create the claims table, whose unique index is the place lock, when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output The migration output.
	 *
	 * @return void
	 */
	private function createClaims(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable(self::CLAIMS) === true) {
			return;
		}

		$table = $schema->createTable(self::CLAIMS);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('run_uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('place', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('owner', Types::STRING, ['notnull' => true, 'length' => 128]);
		$table->addColumn('stream_id', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]);
		$table->addColumn('transition', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]);
		$table->addColumn('claimed_at', Types::DATETIME_MUTABLE, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		// The unique index IS the lock.
		$table->addUniqueIndex(['run_uuid', 'place'], 'or_flowclaim_place_uq');
		// The reaper's read.
		$table->addIndex(['claimed_at'], 'or_flowclaim_at_idx');
		// The per-pass ceiling's read.
		$table->addIndex(['owner'], 'or_flowclaim_owner_idx');
		$output->info(message: 'Created ' . self::CLAIMS);
	}//end createClaims()

	/**
	 * Create the streams table, one row per parallel stream of a run, when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output The migration output.
	 *
	 * @return void
	 */
	private function createStreams(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable(self::STREAMS) === true) {
			return;
		}

		$table = $schema->createTable(self::STREAMS);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
		$table->addColumn('run_uuid', Types::STRING, ['notnull' => true, 'length' => 36]);
		$table->addColumn('stream_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('ordinal_path', Types::STRING, ['notnull' => true, 'length' => 255]);
		$table->addColumn('parent_stream_id', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]);
		// The place currently holding this stream's token: "on what" a
		// branch waits, and how a resumed run knows which token is whose.
		$table->addColumn('place', Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]);
		$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 32]);
		$table->addColumn('resume_at', Types::DATETIME_MUTABLE, ['notnull' => false, 'default' => null]);
		$table->addColumn('next_sequence', Types::INTEGER, ['notnull' => true, 'default' => 1]);
		$table->addColumn('error', Types::TEXT, ['notnull' => false, 'default' => null]);
		$table->addColumn('created', Types::DATETIME_MUTABLE, ['notnull' => false, 'default' => null]);
		$table->addColumn('updated', Types::DATETIME_MUTABLE, ['notnull' => false, 'default' => null]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['run_uuid', 'stream_id'], 'or_flowstream_id_uq');
		$table->addIndex(['run_uuid', 'status'], 'or_flowstream_status_idx');
		$output->info(message: 'Created ' . self::STREAMS);
	}//end createStreams()

	/**
	 * Add `place_items` and `firings` to the runs table where they are missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function addRunColumns(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::RUNS) === false) {
			return;
		}

		$runs = $schema->getTable(self::RUNS);
		self::addColumnIfMissing(
			table: $runs,
			column: ['name' => 'place_items', 'type' => Types::JSON, 'options' => ['notnull' => false, 'default' => null]]
		);
		self::addColumnIfMissing(
			table: $runs,
			column: ['name' => 'firings', 'type' => Types::INTEGER, 'options' => ['notnull' => true, 'default' => 0]]
		);
	}//end addRunColumns()

	/**
	 * Add `stream_id`, `ordinal_path` and the ordinal index to the steps table where they are missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 *
	 * @return void
	 */
	private function addStepColumns(ISchemaWrapper $schema): void {
		if ($schema->hasTable(self::STEPS) === false) {
			return;
		}

		$steps = $schema->getTable(self::STEPS);
		$stream  = ['notnull' => false, 'length' => 64, 'default' => null];
		$ordinal = ['notnull' => false, 'length' => 255, 'default' => null];
		self::addColumnIfMissing(table: $steps, column: ['name' => 'stream_id', 'type' => Types::STRING, 'options' => $stream]);
		self::addColumnIfMissing(table: $steps, column: ['name' => 'ordinal_path', 'type' => Types::STRING, 'options' => $ordinal]);
		if ($steps->hasIndex('or_flowstep_ordinal_idx') === false) {
			$steps->addIndex(['run_uuid', 'ordinal_path', 'sequence'], 'or_flowstep_ordinal_idx');
		}
	}//end addStepColumns()

	/**
	 * Add a column when the table does not have it yet.
	 *
	 * @param ITable|Table         $table  The table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param array<string, mixed> $column The column (`name`), its type (`type`) and its options (`options`).
	 *
	 * @psalm-param array{name: string, type: string, options: array<string, mixed>} $column
	 *
	 * @return void
	 */
	private static function addColumnIfMissing($table, array $column): void {
		if ($table->hasColumn($column['name']) === false) {
			$table->addColumn($column['name'], $column['type'], $column['options']);
		}
	}//end addColumnIfMissing()

	/**
	 * Back-fill streams for in-flight runs and stamp historical step rows.
	 *
	 * One stream per MARKED place on every non-terminal run, ordinals in
	 * sorted place-name order, `next_sequence` from the run's highest step
	 * sequence + 1 so the resumed history continues. Existing step rows are
	 * stamped with the root path and the root stream id. `place_items` is
	 * left null so it seeds from the flat `items` on first read. Guarded on
	 * existence throughout, so a second run creates no duplicate stream and
	 * re-stamps no step.
	 *
	 * Honest caveat, stated here rather than left for someone to discover: a
	 * pre-upgrade run's ordinals are place-name order, not the author's
	 * declaration order, because declaration order was never recorded for a
	 * run already in flight. Such a run is not ordinal-comparable with one
	 * started after the upgrade.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure.
	 * @param array $options Migration options.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The step signature is Nextcloud's.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$now = new DateTime();
		$runsSeeded = 0;
		$stepsStamped = 0;

		foreach ($this->activeRuns() as $row) {
			$stamped = $this->seedRun(row: $row, now: $now);
			if ($stamped === null) {
				continue;
			}

			$runsSeeded++;
			$stepsStamped += $stamped;
		}

		// Historical (terminal) runs' steps are stamped too, so canonical
		// ordering reproduces today's order for every run exactly.
		$stepsStamped += $this->stampUnstampedSteps();

		$output->info(message: sprintf(self::BACK_FILL_SUMMARY, $runsSeeded, $stepsStamped));
	}//end postSchemaChange()

	/**
	 * The uuid, status, marking and resume time of every run in an active status.
	 *
	 * @return array<int, array<string, mixed>> The active runs.
	 */
	private function activeRuns(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid', 'status', 'marking', 'resume_at')
			->from(self::RUNS)
			->where($qb->expr()->in('status', $qb->createNamedParameter(FlowRun::ACTIVE, IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$runs   = $result->fetchAll();
		$result->closeCursor();
		return $runs;
	}//end activeRuns()

	/**
	 * Give one in-flight run a stream per marked place and stamp its steps with the root stream.
	 *
	 * @param array<string, mixed> $row The run's uuid, status, marking and resume time.
	 * @param DateTime             $now The back-fill time.
	 *
	 * @return int|null The step rows stamped, or null when the run was skipped: no uuid,
	 *                  streams already there, or no marked place yet.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function seedRun(array $row, DateTime $now): ?int {
		$uuid = (string)($row['uuid'] ?? '');
		if ($uuid === '' || $this->hasStreams(runUuid: $uuid) === true) {
			return null;
		}

		$places = $this->markedPlaces(marking: ($row['marking'] ?? null));
		if ($places === []) {
			// Queued, never started: its first firing mints the root.
			return null;
		}

		sort($places, SORT_STRING);
		$rootId = $this->insertStreams(base: $this->streamBase(row: $row, now: $now), places: $places);

		return $this->stampSteps(runUuid: $uuid, rootStreamId: $rootId);
	}//end seedRun()

	/**
	 * Insert one stream per place, ordinals in the order given, and answer the first one's id.
	 *
	 * @param array<string, mixed> $base   The columns every stream of the run shares, run_uuid included.
	 * @param array<int, string>   $places The marked places, sorted.
	 *
	 * @return string The root stream id.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	private function insertStreams(array $base, array $places): string {
		$uuid = (string) $base['run_uuid'];
		foreach (array_values($places) as $index => $place) {
			$ordinal = ($index + 1);
			$stream  = ['stream_id' => self::streamIdFor(runUuid: $uuid, ordinal: $ordinal), 'place' => $place];
			$this->insertStream(stream: $base + $stream + ['ordinal_path' => self::ordinalPath(ordinal: $ordinal)]);
		}

		return self::streamIdFor(runUuid: $uuid, ordinal: 1);
	}//end insertStreams()

	/**
	 * The columns every back-filled stream of one run shares: its run, the next sequence and the stream columns.
	 *
	 * @param array<string, mixed> $row The run's uuid, status and resume time.
	 * @param DateTime             $now The back-fill time.
	 *
	 * @return array<string, mixed> The shared columns.
	 */
	private function streamBase(array $row, DateTime $now): array {
		$uuid = (string) ($row['uuid'] ?? '');
		$base = ['run_uuid' => $uuid, 'next_sequence' => ($this->highestSequence(runUuid: $uuid) + 1)];

		return $base + $this->streamColumns(row: $row, now: $now);
	}//end streamBase()

	/**
	 * The columns every back-filled stream of one run shares, apart from its run and next sequence.
	 *
	 * @param array<string, mixed> $row The run's status and resume time.
	 * @param DateTime             $now The back-fill time.
	 *
	 * @return array<string, mixed> The status, resume_at, parent_stream_id, created and updated columns.
	 */
	private function streamColumns(array $row, DateTime $now): array {
		return [
			'status'           => (string) ($row['status'] ?? FlowRun::STATUS_QUEUED),
			'resume_at'        => $this->dateOrNull(value: ($row['resume_at'] ?? null)),
			'parent_stream_id' => null,
			'created'          => $now,
			'updated'          => $now,
		];
	}//end streamColumns()

	/**
	 * The ordinal path of the stream at a 1-based position: the root path for the first, a child path after it.
	 *
	 * @param int $ordinal The stream's position among the run's marked places.
	 *
	 * @return string The ordinal path.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowStream::childPath is a pure path helper on a value object.
	 */
	private static function ordinalPath(int $ordinal): string {
		if ($ordinal === 1) {
			return FlowStream::ROOT_PATH;
		}

		return FlowStream::childPath(parentPath: FlowStream::ROOT_PATH, index: $ordinal);
	}//end ordinalPath()

	/**
	 * Insert one back-filled stream row.
	 *
	 * @param array<string, mixed> $stream The row, column by column; STREAM_TYPES names the non-string columns.
	 *
	 * @return void
	 */
	private function insertStream(array $stream): void {
		$insert = $this->db->getQueryBuilder();
		$values = [];
		foreach ($stream as $column => $value) {
			$values[$column] = $insert->createNamedParameter($value, (self::STREAM_TYPES[$column] ?? IQueryBuilder::PARAM_STR));
		}

		$insert->insert(self::STREAMS)->values($values);
		$insert->executeStatement();
	}//end insertStream()

	/**
	 * A deterministic stream id for a back-filled stream.
	 *
	 * @param string $runUuid The run.
	 * @param int $ordinal The 1-based ordinal.
	 *
	 * @return string The stream id.
	 */
	public static function streamIdFor(string $runUuid, int $ordinal): string {
		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		return substr(sha1($runUuid . ':' . $ordinal), 0, 32);
	}//end streamIdFor()

	/**
	 * Whether a run already has stream rows.
	 *
	 * @param string $runUuid The run.
	 *
	 * @return bool True when streams exist.
	 */
	private function hasStreams(string $runUuid): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('id', 'n'))
			->from(self::STREAMS)
			->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($runUuid)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count > 0;
	}//end hasStreams()

	/**
	 * The marked place names of a stored marking.
	 *
	 * @param mixed $marking The raw column value.
	 *
	 * @return array<int, string> The places.
	 */
	private function markedPlaces(mixed $marking): array {
		if (is_string($marking) === true) {
			$marking = json_decode($marking, true);
		}

		if (is_array($marking) === false) {
			return [];
		}

		return self::placesOfMarking(marking: $marking);
	}//end markedPlaces()

	/**
	 * The marked place names of a decoded marking: a list of names, or a map of name to token count.
	 *
	 * @param array<int|string, mixed> $marking The decoded marking.
	 *
	 * @return array<int, string> The places, each once.
	 */
	private static function placesOfMarking(array $marking): array {
		$places = [];
		foreach ($marking as $key => $value) {
			if (is_int($key) === true) {
				$places[] = (string)$value;
				continue;
			}

			if ((int)$value > 0) {
				$places[] = (string)$key;
			}
		}

		return array_values(array_unique($places));
	}//end placesOfMarking()

	/**
	 * The highest step sequence of a run, 0 when it has none.
	 *
	 * @param string $runUuid The run.
	 *
	 * @return int The highest sequence.
	 */
	private function highestSequence(string $runUuid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('sequence'))
			->from(self::STEPS)
			->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($runUuid)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();

		return (int)($max ?? 0);
	}//end highestSequence()

	/**
	 * Stamp a run's unstamped step rows with the root path and root stream.
	 *
	 * @param string $runUuid The run.
	 * @param string $rootStreamId The root stream id.
	 *
	 * @return int Rows stamped.
	 */
	private function stampSteps(string $runUuid, string $rootStreamId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::STEPS)
			->set('ordinal_path', $qb->createNamedParameter(FlowStream::ROOT_PATH))
			->set('stream_id', $qb->createNamedParameter($rootStreamId))
			->where($qb->expr()->eq('run_uuid', $qb->createNamedParameter($runUuid)))
			->andWhere($qb->expr()->isNull('ordinal_path'));

		return $qb->executeStatement();
	}//end stampSteps()

	/**
	 * Stamp every remaining unstamped step row with the root path.
	 *
	 * @return int Rows stamped.
	 */
	private function stampUnstampedSteps(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::STEPS)
			->set('ordinal_path', $qb->createNamedParameter(FlowStream::ROOT_PATH))
			->where($qb->expr()->isNull('ordinal_path'));

		return $qb->executeStatement();
	}//end stampUnstampedSteps()

	/**
	 * A stored datetime string as a DateTime, or null.
	 *
	 * @param mixed $value The raw column value.
	 *
	 * @return DateTime|null The parsed value.
	 */
	private function dateOrNull(mixed $value): ?DateTime {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTime($value);
		} catch (\Throwable) {
			return null;
		}
	}//end dateOrNull()
}//end class
