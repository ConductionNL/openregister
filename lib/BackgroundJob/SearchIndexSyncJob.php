<?php

/**
 * SearchIndexSyncJob: fills and reconciles the unified search index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncSources;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Every 15 minutes, while the index is on: sync each object table whose rows
 * changed since its last sync, in chunks, for at most RUN_SECONDS per run.
 *
 * A table needs a sync when it was never synced, when its row count differs
 * from its index rows, or when a row updated since its last sync started has
 * an older index row (a write that dispatched no event). Before a table is re-synced its schema
 * stops counting as covered, so unified search opens it the old way until the
 * sync is complete. A run that hits its time budget leaves a cursor and the
 * next run continues the same table (unified-search-index-table 1.3).
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexSyncJob extends TimedJob {

	/**
	 * Seconds one run may spend.
	 *
	 * @var int
	 */
	public const RUN_SECONDS = 30;

	/**
	 * Object rows read per chunk.
	 *
	 * @var int
	 */
	public const CHUNK = 500;

	/**
	 * The object tables of the current pass, by `<register>_<schema>`.
	 *
	 * @var array<string, array{0: int, 1: int, 2: string}>
	 */
	private array $tables = [];

	/**
	 * The sync start time per table key, during the current pass.
	 *
	 * @var array<array-key, int>
	 */
	private array $synced = [];

	/**
	 * The cursor of the table being synced, during the current pass.
	 *
	 * @var array{table: string, lastId: int, startedAt: int}|null
	 */
	private ?array $cursor = null;

	/**
	 * Db, taken from the constructor bundle.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * Config, taken from the constructor bundle.
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * Store, taken from the constructor bundle.
	 *
	 * @var SearchIndexStore
	 */
	private readonly SearchIndexStore $store;

	/**
	 * State, taken from the constructor bundle.
	 *
	 * @var SearchIndexState
	 */
	private readonly SearchIndexState $state;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime             $runtime The job runtime: scheduler clock and run log.
	 * @param SearchIndexSyncSources $sources The database platform and the index the sync works on.
	 */
	public function __construct(
		JobRuntime $runtime,
		SearchIndexSyncSources $sources,
	) {
		$this->db = $sources->platform->db;
		$this->config = $sources->platform->config;
		$this->store = $sources->index->store;
		$this->state = $sources->index->state;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: 900);
		$this->setTimeSensitivity(sensitivity: self::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Run one sync pass.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is fixed by OCP TimedJob::run(); this job takes no argument.
	 */
	#[\Override]
	protected function run($argument): void {
		if ($this->state->enabled() === false || $this->store->supported() === false) {
			return;
		}

		$this->store->ensureIndexes();
		$this->sync(deadline: (time() + self::RUN_SECONDS));
	}//end run()

	/**
	 * Sync the tables that need it until the deadline; then record which schemas are covered.
	 *
	 * @param int $deadline Unix time after which no new chunk starts.
	 *
	 * @return bool Whether every table is in sync.
	 */
	public function sync(int $deadline): bool {
		$this->tables = $this->objectTables();
		$this->synced = array_intersect_key($this->state->syncedTables(), $this->tables);
		$this->cursor = $this->liveCursor();

		$complete = true;
		foreach (array_keys($this->tables) as $key) {
			if ($this->syncEntry(key: $key, deadline: $deadline) === false) {
				$complete = false;
				break;
			}
		}

		$this->state->setSyncedTables(synced: $this->synced);
		$this->state->setCoveredSchemas(schemaIds: $this->covered(tables: $this->tables, synced: $this->synced));

		return $complete;
	}//end sync()

	/**
	 * Bring one table in sync, unless it already is.
	 *
	 * @param string $key      The table key `<register>_<schema>`.
	 * @param int    $deadline Unix time after which no new chunk starts.
	 *
	 * @return bool False when the pass has to stop here: the deadline passed or the table is not done.
	 */
	private function syncEntry(string $key, int $deadline): bool {
		if ($this->resuming(key: $key) === false && $this->inSync(key: $key) === true) {
			return true;
		}

		if (time() >= $deadline) {
			return false;
		}

		$this->openTable(key: $key);
		if ($this->syncTable(key: $key, deadline: $deadline) === false) {
			return false;
		}

		$this->finishTable(key: $key);
		return true;
	}//end syncEntry()

	/**
	 * Whether the stored cursor is on this table, so its sync continues where the last run stopped.
	 *
	 * @param string $key The table key `<register>_<schema>`.
	 *
	 * @return bool
	 */
	private function resuming(string $key): bool {
		return $this->cursor !== null && $this->cursor['table'] === $key;
	}//end resuming()

	/**
	 * Start re-syncing a table unless its cursor is already on it: its schema stops
	 * counting as covered, its cursor starts at the first row and its index rows go.
	 *
	 * @param string $key The table key `<register>_<schema>`.
	 *
	 * @return void
	 */
	private function openTable(string $key): void {
		if ($this->resuming(key: $key) === true) {
			return;
		}

		[$registerId, $schemaId] = $this->tables[$key];
		unset($this->synced[$key]);
		$this->state->setSyncedTables(synced: $this->synced);
		$this->state->setCoveredSchemas(schemaIds: $this->covered(tables: $this->tables, synced: $this->synced));
		$this->cursor = ['table' => $key, 'lastId' => 0, 'startedAt' => time()];
		$this->state->setCursor(cursor: $this->cursor);
		$this->store->removeTable(registerId: $registerId, schemaId: $schemaId);
	}//end openTable()

	/**
	 * Record a table as synced from its cursor's start time and drop the cursor.
	 *
	 * @param string $key The table key `<register>_<schema>`.
	 *
	 * @return void
	 */
	private function finishTable(string $key): void {
		$this->synced[$key] = ($this->cursor['startedAt'] ?? time());
		$this->cursor = null;
		$this->state->setCursor(cursor: null);
		$this->state->setSyncedTables(synced: $this->synced);
	}//end finishTable()

	/**
	 * The stored cursor, or null when there is none or its table no longer exists.
	 *
	 * @return array{table: string, lastId: int, startedAt: int}|null
	 */
	private function liveCursor(): ?array {
		$cursor = $this->state->cursor();
		if ($cursor === null || isset($this->tables[$cursor['table']]) === false) {
			return null;
		}

		return $cursor;
	}//end liveCursor()

	/**
	 * Whether a table's index rows still match it.
	 *
	 * @param string $key The table key `<register>_<schema>`.
	 *
	 * @return bool
	 */
	private function inSync(string $key): bool {
		if (isset($this->synced[$key]) === false) {
			return false;
		}

		try {
			return $this->countMatches(key: $key) === true
				&& $this->staleRow(table: $this->tables[$key][2], since: $this->synced[$key]) === false;
		} catch (\Throwable $e) {
			return false;
		}
	}//end inSync()

	/**
	 * Whether a table has as many rows as the index holds for it.
	 *
	 * @param string $key The table key `<register>_<schema>`.
	 *
	 * @return bool
	 */
	private function countMatches(string $key): bool {
		[$registerId, $schemaId, $table] = $this->tables[$key];
		$count = (int) $this->db->executeQuery('SELECT COUNT(*) FROM "' . $table . '"')->fetchOne();

		return $count === $this->store->countTable(registerId: $registerId, schemaId: $schemaId);
	}//end countMatches()

	/**
	 * A row written after the sync started whose index row is older: a write that dispatched no event.
	 *
	 * The index time is stored to the second, so two seconds of slack keep an event-written row in sync.
	 *
	 * @param string $table The full table name.
	 * @param int    $since The sync start time of the table.
	 *
	 * @return mixed The first column of such a row, or false when there is none.
	 */
	private function staleRow(string $table, int $since): mixed {
		return $this->db->executeQuery(
			'SELECT 1 FROM "' . $table . '" t LEFT JOIN *PREFIX*' . SearchIndexStore::TABLE . ' i ON i.object_uuid = t._uuid'
			. ' WHERE t._updated >= to_timestamp(?) AT TIME ZONE \'UTC\''
			. ' AND (i.indexed_at IS NULL OR i.indexed_at < t._updated - INTERVAL \'2 seconds\') LIMIT 1',
			[(string) $since]
		)->fetchOne();
	}//end staleRow()

	/**
	 * Index a table's rows from the cursor on, until done or the deadline.
	 *
	 * The cursor's lastId moves on with every chunk.
	 *
	 * @param string $key      The table key `<register>_<schema>`.
	 * @param int    $deadline Unix time after which no new chunk starts.
	 *
	 * @return bool Whether the table is done.
	 */
	private function syncTable(string $key, int $deadline): bool {
		[$registerId, $schemaId, $table] = $this->tables[$key];
		do {
			$rows = $this->readChunk(table: $table);
			if ($rows === null) {
				return false;
			}

			$this->indexChunk(rows: $rows, ids: [$registerId, $schemaId]);
			$full = (count($rows) === self::CHUNK);
		} while ($full === true && time() < $deadline);

		return $full === false;
	}//end syncTable()

	/**
	 * Index a chunk of object rows and move the cursor past it; an empty chunk changes nothing.
	 *
	 * @param array<int, array<string, mixed>> $rows The object rows, ordered by `_id`.
	 * @param array{0: int, 1: int}            $ids  The register and schema id.
	 *
	 * @return void
	 */
	private function indexChunk(array $rows, array $ids): void {
		if ($rows === []) {
			return;
		}

		$this->store->insertRows(rows: $this->indexRows(rows: $rows, ids: $ids));
		$this->cursor['lastId'] = (int) end($rows)['_id'];
		$this->state->setCursor(cursor: $this->cursor);
	}//end indexChunk()

	/**
	 * The next chunk of a table's rows after the cursor, or null when the table cannot be read.
	 *
	 * @param string $table The full table name.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function readChunk(string $table): ?array {
		try {
			return $this->db->executeQuery(
				'SELECT * FROM "' . $table . '" WHERE _id > ? ORDER BY _id LIMIT ' . self::CHUNK,
				[(string) $this->cursor['lastId']]
			)->fetchAll();
		} catch (\Throwable $e) {
			$this->logger->warning('[SearchIndex] Could not read {table}: {error}', ['table' => $table, 'error' => $e->getMessage()]);
			return null;
		}
	}//end readChunk()

	/**
	 * The index rows of a chunk of object rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The object rows.
	 * @param array{0: int, 1: int}            $ids  The register and schema id.
	 *
	 * @return array<int, array{uuid: string, register: int, schema: int, text: string}>
	 */
	private function indexRows(array $rows, array $ids): array {
		$out = [];
		foreach ($rows as $row) {
			$indexRow = $this->indexRow(row: $row, ids: $ids);
			if ($indexRow !== null) {
				$out[] = $indexRow;
			}
		}

		return $out;
	}//end indexRows()

	/**
	 * The index row of one object row, or null when it has no uuid.
	 *
	 * @param array<string, mixed> $row The object row.
	 * @param array{0: int, 1: int} $ids The register and schema id.
	 *
	 * @return array{uuid: string, register: int, schema: int, text: string}|null
	 */
	private function indexRow(array $row, array $ids): ?array {
		$uuid = (string) ($row['_uuid'] ?? '');
		if ($uuid === '') {
			return null;
		}

		return [
			'uuid'     => $uuid,
			'register' => $ids[0],
			'schema'   => $ids[1],
			'text'     => $this->indexText(row: $row, schemaId: $ids[1]),
		];
	}//end indexRow()

	/**
	 * The searchable text of an object row: its name, description and summary, then its property values.
	 *
	 * A text cut to the index's limit marks the schema.
	 *
	 * @param array<string, mixed> $row      The object row; columns starting with `_` are metadata.
	 * @param int                  $schemaId The schema id.
	 *
	 * @return string
	 */
	private function indexText(array $row, int $schemaId): string {
		$values = array_filter($row, static fn (string $column): bool => str_starts_with($column, '_') === false, ARRAY_FILTER_USE_KEY);
		$text   = SearchIndexText::of(metadata: [$row['_name'] ?? null, $row['_description'] ?? null, $row['_summary'] ?? null], values: $values);
		if (SearchIndexText::isCut(text: $text) === true) {
			$this->state->markCut(schemaId: $schemaId);
		}

		return $text;
	}//end indexText()

	/**
	 * The object tables, by `<register>_<schema>`.
	 *
	 * @return array<string, array{0: int, 1: int, 2: string}> Register id, schema id, full table name.
	 */
	private function objectTables(): array {
		$prefix = $this->config->getSystemValueString('dbtableprefix', 'oc_');
		$result = $this->db->executeQuery(
			'SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name LIKE ?',
			[$prefix . 'openregister_table_%']
		);
		$tables = $this->tablesByKey(names: $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();

		return $tables;
	}//end objectTables()

	/**
	 * The object table names by `<register>_<schema>`, in natural key order; other names are left out.
	 *
	 * @param array<int, mixed> $names The table names.
	 *
	 * @return array<string, array{0: int, 1: int, 2: string}> Register id, schema id, full table name.
	 */
	private function tablesByKey(array $names): array {
		$tables = [];
		foreach ($names as $name) {
			if (preg_match('/openregister_table_(\d+)_(\d+)$/', (string) $name, $matches) === 1) {
				$tables[$matches[1] . '_' . $matches[2]] = [(int) $matches[1], (int) $matches[2], (string) $name];
			}
		}

		ksort($tables, SORT_NATURAL);

		return $tables;
	}//end tablesByKey()

	/**
	 * The schemas whose every object table is synced.
	 *
	 * @param array<string, array{0: int, 1: int, 2: string}> $tables The object tables.
	 * @param array<string, int>                              $synced The sync start time per table key.
	 *
	 * @return array<int, int>
	 */
	private function covered(array $tables, array $synced): array {
		$covered = [];
		foreach ($tables as $key => [, $schemaId]) {
			$covered[$schemaId] = (($covered[$schemaId] ?? true) && isset($synced[$key]));
		}

		return array_keys(array_filter($covered));
	}//end covered()
}//end class
