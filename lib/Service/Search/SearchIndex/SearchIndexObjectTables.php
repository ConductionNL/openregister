<?php

/**
 * SearchIndexObjectTables: the object tables the search index sync reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search\SearchIndex
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search\SearchIndex;

use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Lists the object tables and reads their row counts, stale rows and row chunks for the search index sync.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
final class SearchIndexObjectTables {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The database, for the object tables.
	 * @param IConfig         $config The system config, for the table prefix.
	 * @param LoggerInterface $logger Receives a table that could not be read.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The object tables, by `<register>_<schema>`.
	 *
	 * @return array<string, array{0: int, 1: int, 2: string}> Register id, schema id, full table name.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function all(): array {
		$prefix = $this->config->getSystemValueString('dbtableprefix', 'oc_');
		$result = $this->db->executeQuery(
			'SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() AND table_name LIKE ?',
			[$prefix . 'openregister_table_%']
		);
		$tables = self::byKey(names: $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();

		return $tables;
	}//end all()

	/**
	 * The number of rows in a table.
	 *
	 * @param string $table The full table name.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function rowCount(string $table): int {
		return (int) $this->db->executeQuery('SELECT COUNT(*) FROM "' . $table . '"')->fetchOne();
	}//end rowCount()

	/**
	 * A row written after the sync started whose index row is older: a write that dispatched no event.
	 *
	 * The index time is stored to the second, so two seconds of slack keep an event-written row in sync.
	 *
	 * @param string $table The full table name.
	 * @param int    $since The sync start time of the table.
	 *
	 * @return mixed The first column of such a row, or false when there is none.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function staleRow(string $table, int $since): mixed {
		return $this->db->executeQuery(
			'SELECT 1 FROM "' . $table . '" t LEFT JOIN *PREFIX*' . SearchIndexStore::TABLE . ' i ON i.object_uuid = t._uuid'
			. ' WHERE t._updated >= to_timestamp(?) AT TIME ZONE \'UTC\''
			. ' AND (i.indexed_at IS NULL OR i.indexed_at < t._updated - INTERVAL \'2 seconds\') LIMIT 1',
			[(string) $since]
		)->fetchOne();
	}//end staleRow()

	/**
	 * The next chunk of a table's rows after an id, or null when the table cannot be read.
	 *
	 * @param string $table   The full table name.
	 * @param int    $afterId The last row id already read.
	 * @param int    $limit   Rows per chunk.
	 *
	 * @return array<int, array<string, mixed>>|null
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function chunkAfter(string $table, int $afterId, int $limit): ?array {
		try {
			return $this->db->executeQuery(
				'SELECT * FROM "' . $table . '" WHERE _id > ? ORDER BY _id LIMIT ' . $limit,
				[(string) $afterId]
			)->fetchAll();
		} catch (\Throwable $e) {
			$this->logger->warning('[SearchIndex] Could not read {table}: {error}', ['table' => $table, 'error' => $e->getMessage()]);
			return null;
		}
	}//end chunkAfter()

	/**
	 * The object table names by `<register>_<schema>`, in natural key order; other names are left out.
	 *
	 * @param array<int, mixed> $names The table names.
	 *
	 * @return array<string, array{0: int, 1: int, 2: string}> Register id, schema id, full table name.
	 */
	private static function byKey(array $names): array {
		$tables = [];
		foreach ($names as $name) {
			if (preg_match('/openregister_table_(\d+)_(\d+)$/', (string) $name, $matches) === 1) {
				$tables[$matches[1] . '_' . $matches[2]] = [(int) $matches[1], (int) $matches[2], (string) $name];
			}
		}

		ksort($tables, SORT_NATURAL);

		return $tables;
	}//end byKey()
}//end class
