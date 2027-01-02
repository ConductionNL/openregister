<?php

/**
 * OpenRegister Dutch column catalogue
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

use Exception;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCP\DB\IPreparedStatement;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Lists the register shard tables and the columns of a table, read from the database catalogue.
 */
final class DutchColumnCatalogue {

	/**
	 * Slug prefix of the registers in scope.
	 *
	 * OpenRegister owns FOURTEEN registers. The renamed properties live in two of
	 * them — `ori` and `credential-broker` — verified per file rather than assumed
	 * from the app name. A single `ori%` match would silently skip the other, and
	 * its column would keep the Dutch name for ever while every read looked at the
	 * English one.
	 *
	 * The BAG / BRP / KvK / DSO registers are deliberately absent: those mirror
	 * NATIONAL BASE REGISTRIES, their field names ARE the published standard, and
	 * all 91 of their properties are excluded from the rename entirely.
	 *
	 * @var array<int, string>
	 */
	private const REGISTER_SLUG_PREFIXES = ['ori', 'credential-broker'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the shard tables of every register whose slug starts with the prefix.
	 *
	 * Table discovery goes through information_schema, NOT IDBConnection:
	 * OCP\IDBConnection exposes neither getSchema() nor getPrefix(), and calling
	 * either is a runtime fatal that `php -l` and phpcs both report as clean.
	 * Matching anchors on the `openregister_table_` MARKER rather than a computed
	 * prefix, because getTableName('') yields the literal `*PREFIX*` placeholder
	 * which a raw information_schema string never resolves.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	public function shardTables(): array {
		return $this->shardTablesOf(ids: $this->registerIds());
	}

	/**
	 * Resolve the shard tables of the one register that has exactly this slug.
	 *
	 * @param string $slug The register slug.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	public function shardTablesOfRegister(string $slug): array {
		try {
			$rows = $this->db->executeQuery(
				'SELECT id FROM `*PREFIX*openregister_registers` WHERE slug = ?',
				[$slug]
			)->fetchAll(\PDO::FETCH_COLUMN);
		} catch (Exception $e) {
			$this->logger->warning(
				'DutchColumnCatalogue: could not resolve the register; skipping.',
				['slug' => $slug, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->shardTablesOf(ids: array_values((array)$rows));
	}

	/**
	 * Resolve the shard tables of the registers with these ids.
	 *
	 * @param array<int, mixed> $ids Register ids.
	 *
	 * @return array<int, string>
	 */
	private function shardTablesOf(array $ids): array {
		if ($ids === []) {
			return [];
		}

		$names = $this->openRegisterTableNames();
		if ($names === []) {
			return [];
		}

		$markers = [];
		foreach ($ids as $id) {
			$markers[] = 'openregister_table_' . ((int)$id) . '_';
		}

		return self::matchingShards(names: $names, markers: $markers);
	}

	/**
	 * The table names that are a numbered shard of one of the registers.
	 *
	 * @param array<int, string> $names   Table names.
	 * @param array<int, string> $markers `openregister_table_<registerId>_` markers.
	 *
	 * @return array<int, string> The shard tables, each once, in listing order.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	private static function matchingShards(array $names, array $markers): array {
		$tables = [];
		foreach ($names as $name) {
			foreach ($markers as $marker) {
				$offset = strpos($name, $marker);
				if ($offset !== false && ctype_digit(substr($name, ($offset + strlen($marker)))) === true) {
					$tables[] = $name;
				}
			}
		}

		return array_values(array_unique($tables));
	}//end matchingShards()

	/**
	 * Ids of every register whose slug starts with the prefix.
	 *
	 * Split out of shardTables() only to keep that method under phpmd's
	 * cyclomatic-complexity limit; the behaviour is unchanged.
	 *
	 * @return array<int, mixed>
	 */
	private function registerIds(): array {
		try {
			$ids = [];
			foreach (self::REGISTER_SLUG_PREFIXES as $prefix) {
				$ids = array_merge($ids, $this->registerIdsWithPrefix(prefix: $prefix));
			}

			return array_values(array_unique($ids));
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not resolve the registers; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}
	}

	/**
	 * The ids of the registers whose slug starts with a prefix.
	 *
	 * @param string $prefix The slug prefix.
	 *
	 * @return array<int, mixed> The ids.
	 *
	 * @throws Exception When the query fails.
	 */
	private function registerIdsWithPrefix(string $prefix): array {
		$rows = $this->db->executeQuery(
			'SELECT id FROM `*PREFIX*openregister_registers` WHERE slug LIKE ?',
			[$prefix . '%']
		)->fetchAll(\PDO::FETCH_COLUMN);

		return (array)$rows;
	}//end registerIdsWithPrefix()

	/**
	 * Every table name containing the openregister shard marker.
	 *
	 * @return array<int, string>
	 */
	private function openRegisterTableNames(): array {
		if ($this->isSqlite() === true) {
			return $this->sqliteTableNames();
		}

		return $this->namesFrom(
			sql: 'SELECT table_name AS name FROM information_schema.tables WHERE table_name LIKE :pattern AND table_schema = '
				. $this->currentSchemaFunction(),
			bindings: ['pattern' => '%openregister\_table\_%']
		);
	}//end openRegisterTableNames()

	/**
	 * List the column names of a table.
	 *
	 * @param string $table Table name.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	public function columnsOf(string $table): array {
		if ($this->isSqlite() === true) {
			return $this->sqliteColumnsOf(table: $table);
		}

		return $this->namesFrom(
			sql: 'SELECT column_name AS name FROM information_schema.columns WHERE table_name = :table AND table_schema = '
				. $this->currentSchemaFunction(),
			bindings: ['table' => $table]
		);
	}//end columnsOf()

	/**
	 * Whether the connection is SQLite, which has no information_schema.
	 *
	 * @return bool
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	private function isSqlite(): bool {
		try {
			return $this->db->getDatabasePlatform() instanceof SqlitePlatform;
		} catch (\Throwable) {
			return false;
		}
	}//end isSqlite()

	/**
	 * Every table name containing the shard marker, read from `sqlite_master`.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	private function sqliteTableNames(): array {
		return $this->namesFrom(
			sql: "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE :pattern ORDER BY name",
			bindings: ['pattern' => '%openregister_table_%']
		);
	}//end sqliteTableNames()

	/**
	 * The column names of a table, read from SQLite's own catalogue.
	 *
	 * @param string $table Table name.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	private function sqliteColumnsOf(string $table): array {
		return $this->namesFrom(
			sql: 'SELECT name FROM pragma_table_info(:table)',
			bindings: ['table' => $table]
		);
	}//end sqliteColumnsOf()

	/**
	 * Run a catalogue query and return its `name` column; a failed query is logged and yields no names.
	 *
	 * @param string                $sql      The query, selecting one column named `name`.
	 * @param array<string, string> $bindings The named values; a `table` binding is logged with a failure.
	 *
	 * @return array<int, string> The names.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 */
	private function namesFrom(string $sql, array $bindings): array {
		try {
			return self::namesIn(stmt: $this->executed(sql: $sql, bindings: $bindings), column: 'name');
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not read the catalogue; skipping.',
				($bindings + ['exception' => $e->getMessage()])
			);
			return [];
		}
	}//end namesFrom()

	/**
	 * Prepare a statement, bind its named values in order and execute it.
	 *
	 * @param string                $sql      The query.
	 * @param array<string, string> $bindings The named values.
	 *
	 * @return IPreparedStatement The executed statement.
	 *
	 * @throws \Throwable When the statement cannot be prepared or executed.
	 */
	private function executed(string $sql, array $bindings): IPreparedStatement {
		$stmt = $this->db->prepare($sql);
		foreach ($bindings as $name => $value) {
			$stmt->bindValue($name, $value);
		}

		$stmt->execute();

		return $stmt;
	}//end executed()

	/**
	 * The non-empty values of one column of an executed statement, in row order.
	 *
	 * @param IPreparedStatement $stmt   The executed statement.
	 * @param string             $column The column holding the name.
	 *
	 * @return array<int, string> The names.
	 */
	private static function namesIn(IPreparedStatement $stmt, string $column): array {
		$names = [];
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$name = (string)($row[$column] ?? '');
			if ($name !== '') {
				$names[] = $name;
			}
		}

		return $names;
	}//end namesIn()

	/**
	 * The SQL function that names the instance's own database, to keep a catalogue query inside it.
	 *
	 * @return string
	 */
	private function currentSchemaFunction(): string {
		if (stripos(get_debug_type($this->db->getDatabasePlatform()), 'PostgreSQL') !== false) {
			return 'current_schema()';
		}

		return 'DATABASE()';
	}//end currentSchemaFunction()
}//end class
