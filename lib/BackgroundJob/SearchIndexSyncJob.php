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
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText;
use OCP\AppFramework\Utility\ITimeFactory;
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
	 * Constructor.
	 *
	 * @param ITimeFactory     $time   The clock.
	 * @param IDBConnection    $db     The database, for the object tables.
	 * @param IConfig          $config The system config, for the table prefix.
	 * @param SearchIndexStore $store  The index.
	 * @param SearchIndexState $state  The flag, sync times and cursor.
	 * @param LoggerInterface  $logger Receives a table that failed to sync.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IDBConnection $db,
		private readonly IConfig $config,
		private readonly SearchIndexStore $store,
		private readonly SearchIndexState $state,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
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
		$tables = $this->objectTables();
		$synced = array_intersect_key($this->state->syncedTables(), $tables);
		$cursor = $this->liveCursor(tables: $tables);

		$complete = true;
		foreach ($tables as $key => [$registerId, $schemaId, $table]) {
			$resuming = ($cursor !== null && $cursor['table'] === $key);
			if ($resuming === false && $this->inSync(key: $key, synced: $synced, ids: [$registerId, $schemaId], table: $table) === true) {
				continue;
			}

			if (time() >= $deadline) {
				$complete = false;
				break;
			}

			if ($resuming === false) {
				unset($synced[$key]);
				$this->state->setSyncedTables(synced: $synced);
				$this->state->setCoveredSchemas(schemaIds: $this->covered(tables: $tables, synced: $synced));
				$cursor = ['table' => $key, 'lastId' => 0, 'startedAt' => time()];
				$this->state->setCursor(cursor: $cursor);
				$this->store->removeTable(registerId: $registerId, schemaId: $schemaId);
			}

			$done = $this->syncTable(cursor: $cursor, ids: [$registerId, $schemaId], table: $table, deadline: $deadline);
			if ($done === false) {
				$complete = false;
				break;
			}

			$synced[$key] = $cursor['startedAt'];
			$cursor = null;
			$this->state->setCursor(cursor: null);
			$this->state->setSyncedTables(synced: $synced);
		}//end foreach

		$this->state->setSyncedTables(synced: $synced);
		$this->state->setCoveredSchemas(schemaIds: $this->covered(tables: $tables, synced: $synced));

		return $complete;
	}//end sync()

	/**
	 * The stored cursor, or null when there is none or its table no longer exists.
	 *
	 * @param array<string, array{0: int, 1: int, 2: string}> $tables The object tables by key.
	 *
	 * @return array{table: string, lastId: int, startedAt: int}|null
	 */
	private function liveCursor(array $tables): ?array {
		$cursor = $this->state->cursor();
		if ($cursor === null || isset($tables[$cursor['table']]) === false) {
			return null;
		}

		return $cursor;
	}//end liveCursor()

	/**
	 * Whether a table's index rows still match it.
	 *
	 * @param string             $key    The table key `<register>_<schema>`.
	 * @param array<string, int> $synced The sync start time per table key.
	 * @param array{0: int, 1: int} $ids The register and schema id.
	 * @param string             $table  The full table name.
	 *
	 * @return bool
	 */
	private function inSync(string $key, array $synced, array $ids, string $table): bool {
		if (isset($synced[$key]) === false) {
			return false;
		}

		try {
			$count = (int) $this->db->executeQuery('SELECT COUNT(*) FROM "' . $table . '"')->fetchOne();
			if ($count !== $this->store->countTable(registerId: $ids[0], schemaId: $ids[1])) {
				return false;
			}

			// A row written after the sync started whose index row is older: a write that dispatched no event.
			// The index time is stored to the second, so two seconds of slack keep an event-written row in sync.
			$stale = $this->db->executeQuery(
				'SELECT 1 FROM "' . $table . '" t LEFT JOIN *PREFIX*' . SearchIndexStore::TABLE . ' i ON i.object_uuid = t._uuid'
				. ' WHERE t._updated >= to_timestamp(?) AT TIME ZONE \'UTC\''
				. ' AND (i.indexed_at IS NULL OR i.indexed_at < t._updated - INTERVAL \'2 seconds\') LIMIT 1',
				[(string) $synced[$key]]
			)->fetchOne();
		} catch (\Throwable $e) {
			return false;
		}

		return $stale === false;
	}//end inSync()

	/**
	 * Index a table's rows from the cursor on, until done or the deadline.
	 *
	 * @param array{table: string, lastId: int, startedAt: int} $cursor   The cursor; its lastId moves on.
	 * @param array{0: int, 1: int}                             $ids      The register and schema id.
	 * @param string                                            $table    The full table name.
	 * @param int                                               $deadline Unix time after which no new chunk starts.
	 *
	 * @return bool Whether the table is done.
	 */
	private function syncTable(array &$cursor, array $ids, string $table, int $deadline): bool {
		while (true) {
			try {
				$rows = $this->db->executeQuery(
					'SELECT * FROM "' . $table . '" WHERE _id > ? ORDER BY _id LIMIT ' . self::CHUNK,
					[(string) $cursor['lastId']]
				)->fetchAll();
			} catch (\Throwable $e) {
				$this->logger->warning('[SearchIndex] Could not read {table}: {error}', ['table' => $table, 'error' => $e->getMessage()]);
				return false;
			}

			if ($rows === []) {
				return true;
			}

			$this->store->insertRows(rows: $this->indexRows(rows: $rows, ids: $ids));
			$cursor['lastId'] = (int) end($rows)['_id'];
			$this->state->setCursor(cursor: $cursor);
			if (count($rows) < self::CHUNK) {
				return true;
			}

			if (time() >= $deadline) {
				return false;
			}
		}//end while
	}//end syncTable()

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
			$uuid = (string) ($row['_uuid'] ?? '');
			if ($uuid === '') {
				continue;
			}

			$values = array_filter($row, static fn (string $column): bool => str_starts_with($column, '_') === false, ARRAY_FILTER_USE_KEY);
			$text   = SearchIndexText::of(metadata: [$row['_name'] ?? null, $row['_description'] ?? null, $row['_summary'] ?? null], values: $values);
			if (SearchIndexText::isCut(text: $text) === true) {
				$this->state->markCut(schemaId: $ids[1]);
			}

			$out[] = [
				'uuid'     => $uuid,
				'register' => $ids[0],
				'schema'   => $ids[1],
				'text'     => $text,
			];
		}

		return $out;
	}//end indexRows()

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
		$tables = [];
		foreach ($result->fetchAll(\PDO::FETCH_COLUMN) as $name) {
			if (preg_match('/openregister_table_(\d+)_(\d+)$/', (string) $name, $matches) === 1) {
				$tables[$matches[1] . '_' . $matches[2]] = [(int) $matches[1], (int) $matches[2], (string) $name];
			}
		}

		$result->closeCursor();
		ksort($tables, SORT_NATURAL);

		return $tables;
	}//end objectTables()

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
