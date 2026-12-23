<?php

/**
 * MagicPlainIndexes: the equality, composite and MySQL owner indexes of a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Creates the equality index of a required property, composite indexes and the MySQL live-owner index.
 */
class MagicPlainIndexes
{
	/**
	 * How many leading characters of a text column MySQL and MariaDB index.
	 */
	private const TEXT_PREFIX_LENGTH = 191;

	/**
	 * Build the creator.
	 *
	 * @param IDBConnection   $db     The connection.
	 * @param LoggerInterface $logger Receives the outcome.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Create the identity index of a schema.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass.
	 * @param Schema             $schema The schema whose identity is indexed.
	 *
	 * @return string|null The index name, or null when there is none to make or it failed.
	 */
	public function createIdentityIndex(MagicTableIndexRun $run, Schema $schema): ?string {
		return (new MagicTableIdentityIndex(db: $this->db, logger: $this->logger))->create(run: $run, schema: $schema);
	}//end createIdentityIndex()

	/**
	 * The quoted name of the column the run is positioned on.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass, positioned on the column.
	 *
	 * @return string
	 */
	public function quotedColumn(MagicTableIndexRun $run): string {
		return (new MagicColumnSql(isPostgres: $run->isPostgres))->quote(name: $run->column);
	}//end quotedColumn()

	/**
	 * Create the equality index of a required property's column.
	 *
	 * On PostgreSQL a text column gets a hash index: it serves `=` at any value
	 * length, where a btree refuses a row past about 2.7 kB. MySQL and MariaDB
	 * index a text column by its leading characters, which serves `=` too. Every
	 * other column gets a btree. A failing statement is logged; the pass goes on.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass, positioned on the column.
	 * @param bool               $isText Whether the column holds text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function createEqualityIndex(MagicTableIndexRun $run, bool $isText): void {
		$sql = $this->equalityIndexSql(run: $run, isText: $isText);

		try {
			$this->db->executeStatement($sql);
		} catch (Exception $e) {
			// An index that already exists (MySQL has no IF NOT EXISTS) or a column it cannot serve.
			$this->logger->debug(
				message: '[MagicMapper] Skipped the equality index of a required property',
				context: ['tableName' => $run->tableName, 'column' => $run->column, 'error' => $e->getMessage()]
			);
		}
	}//end createEqualityIndex()

	/**
	 * The statement that creates a column's equality index on this platform.
	 *
	 * @param MagicTableIndexRun $run    The index-creation pass, positioned on the column.
	 * @param bool               $isText Whether the column holds text.
	 *
	 * @return string
	 */
	private function equalityIndexSql(MagicTableIndexRun $run, bool $isText): string {
		$name  = $run->columnIndexName(suffix: MagicTableIndexer::EQUALITY_SUFFIX);
		$table = $run->fullTableName;
		$col   = $run->quotedColumn;
		if ($run->isPostgres === true) {
			// A hash index serves `=` on text at any length, where a btree refuses a row past about 2.7 kB.
			return "CREATE INDEX IF NOT EXISTS {$name} ON {$table} ".$this->textOnly(isText: $isText, clause: 'USING HASH ')."({$col})";
		}

		if ($this->isSqlite() === true) {
			return "CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$col})";
		}

		// MySQL and MariaDB have no IF NOT EXISTS and index a text column by its leading characters.
		$prefix = $this->textOnly(isText: $isText, clause: '('.self::TEXT_PREFIX_LENGTH.')');

		return "CREATE INDEX {$name} ON {$table} ({$col}{$prefix})";
	}//end equalityIndexSql()

	/**
	 * The clause when the column is text, else nothing.
	 *
	 * @param bool   $isText Whether the column is text.
	 * @param string $clause The SQL to add for a text column.
	 *
	 * @return string
	 */
	private function textOnly(bool $isText, string $clause): string {
		if ($isText === true) {
			return $clause;
		}

		return '';
	}//end textOnly()

	/**
	 * Whether the connection is SQLite.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function isSqlite(): bool {
		return stripos($this->db->getDatabasePlatform()::class, 'Sqlite') !== false;
	}//end isSqlite()

	/**
	 * Create one composite index; a failing statement is logged and the pass goes on.
	 *
	 * @param MagicTableIndexRun $run     The index-creation pass.
	 * @param list<string>       $columns The column names, in index order.
	 *
	 * @return void
	 */
	public function createCompositeIndex(MagicTableIndexRun $run, array $columns): void {
		try {
			$this->db->executeStatement(self::compositeIndexSql(run: $run, columns: $columns));
			$run->compositeIndexes[] = implode('+', $columns);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped composite index (already present or incompatible column)',
				context: ['tableName' => $run->tableName, 'columns' => $columns, 'error' => $e->getMessage()]
			);
		}
	}//end createCompositeIndex()

	/**
	 * The statement that creates a composite index, named after a hash of its columns.
	 *
	 * @param MagicTableIndexRun $run     The index-creation pass.
	 * @param list<string>       $columns The column names, in index order.
	 *
	 * @return string The CREATE INDEX statement.
	 */
	private static function compositeIndexSql(MagicTableIndexRun $run, array $columns): string {
		$sql    = new MagicColumnSql(isPostgres: $run->isPostgres);
		$name   = $run->tableName . '_' . substr(md5(implode(',', $columns)), 0, 12) . '_cmp_idx';
		$quoted = implode(', ', array_map(static fn (string $column): string => $sql->quote(name: $column), $columns));
		$exists = 'IF NOT EXISTS ';
		if ($run->isPostgres === false) {
			$exists = '';
		}

		return "CREATE INDEX {$exists}{$name} ON {$run->fullTableName} ({$quoted})";
	}//end compositeIndexSql()

	/**
	 * Create the composite (_deleted, _owner) index on MySQL/MariaDB.
	 *
	 * MySQL/MariaDB have no partial indexes, so the "WHERE _owner = ? AND
	 * _deleted IS NULL" access pattern gets the closest composite index.
	 * `CREATE INDEX IF NOT EXISTS` is not portable across older MySQL, so a
	 * duplicate-index error is treated as a no-op.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	public function createMySqlDeletedOwnerIndex(MagicTableIndexRun $run): void {
		try {
			$this->db->executeStatement(
				"CREATE INDEX {$run->tableName}_deleted_owner_idx ON {$run->fullTableName} (_deleted, _owner)"
			);
		} catch (\Exception $e) {
			// Index already exists (no IF NOT EXISTS on MySQL): ignore.
			$this->logger->debug(
				message: '[MagicMapper] Skipped _deleted/_owner index',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end createMySqlDeletedOwnerIndex()
}//end class
