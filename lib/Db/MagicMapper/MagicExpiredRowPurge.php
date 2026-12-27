<?php

/**
 * Hard-deletes expired raw rows of a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The expiry sweep of raw rows, split out of {@see MagicBulkHandler}.
 */
final class MagicExpiredRowPurge {

	/**
	 * Metadata columns whose value keeps a row from the expiry purge: an archived,
	 * frozen or locked row, or one with retention metadata (a legal hold lives there).
	 *
	 * @var list<string>
	 */
	private const PURGE_KEEPING_COLUMNS = ['_archived', '_frozen', '_locked', '_retention'];

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql         $sql         The connection and logger holder.
	 * @param MagicBulkTableColumns $columns     The table column reader.
	 * @param ObjectIndexMapper|null $objectIndex The object index to resync after a purge.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicBulkTableColumns $columns,
		private readonly ?ObjectIndexMapper $objectIndex=null,
	) {
	}//end __construct()

	/**
	 * Hard-delete every row of a table whose `_expires` has passed, keeping archived, frozen, locked and retained rows.
	 *
	 * @param RegisterSchema $table     The register and schema of the table.
	 * @param string         $tableName The bare table name to sweep.
	 *
	 * @return int The number of rows removed.
	 *
	 * @throws \OCP\DB\Exception If the delete fails.
	 */
	public function purge(RegisterSchema $table, string $tableName): int {
		$columns = $this->purgeColumns(tableName: $tableName);
		if ($columns === []) {
			return 0;
		}

		$qb = $this->expiredRowsDelete(table: $table, tableName: $tableName);
		$this->keepRowsWithValueIn(qb: $qb, columns: $columns);

		$purged = $qb->executeStatement();
		if ($purged > 0) {
			$this->objectIndex?->resync(tableName: $tableName);
		}

		$this->logPurge(table: $table, where: ['table' => $tableName, 'purged' => $purged]);
		return $purged;
	}//end purge()

	/**
	 * The columns of the table to purge; when they cannot be read the purge is skipped, and that is logged.
	 *
	 * @param string $tableName The table name.
	 *
	 * @return array<int, string> The columns, empty when they could not be read.
	 */
	private function purgeColumns(string $tableName): array {
		$columns = $this->columns->of(tableName: $tableName);
		if ($columns === []) {
			$this->sql->logger->warning(
				message: '[MagicBulkHandler] Skipped the expiry purge: the table columns could not be read',
				context: ['file' => __FILE__, 'line' => __LINE__, 'table' => $tableName]
			);
		}

		return $columns;
	}//end purgeColumns()
	/**
	 * Record a purge: info, not debug, since this is destruction and the count is the only record of it.
	 *
	 * @param RegisterSchema       $table The register and schema of the table.
	 * @param array<string, mixed> $where The table name and the number of rows purged.
	 *
	 * @return void
	 */
	private function logPurge(RegisterSchema $table, array $where): void {
		$this->sql->logger->info(
			message: '[MagicBulkHandler] Purged expired raw rows',
			context: array_merge(
				['file' => __FILE__, 'line' => __LINE__, 'register' => $table->register->getId(), 'schema' => $table->schema->getId()],
				$where
			)
		);
	}//end logPurge()
	/**
	 * The DELETE of a register+schema table's rows whose `_expires` has passed, by the database clock.
	 *
	 * @param RegisterSchema $table     The register and schema whose rows are swept.
	 * @param string         $tableName The bare (unprefixed) table name to sweep.
	 *
	 * @return IQueryBuilder The delete, ready for further conditions.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	private function expiredRowsDelete(RegisterSchema $table, string $tableName): IQueryBuilder {
		$qb = $this->sql->db->getQueryBuilder();
		$qb->delete($tableName)
			->where($qb->expr()->eq('_register', $qb->createNamedParameter($table->register->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('_schema', $qb->createNamedParameter($table->schema->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('_expires'))
			->andWhere($qb->expr()->lt('_expires', $qb->createFunction('NOW()')));

		return $qb;
	}//end expiredRowsDelete()
	/**
	 * Keep every row with a value in one of the PURGE_KEEPING_COLUMNS the table has.
	 *
	 * @param IQueryBuilder     $qb      The delete.
	 * @param array<int, mixed> $columns The columns of the table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	private function keepRowsWithValueIn(IQueryBuilder $qb, array $columns): void {
		foreach (self::PURGE_KEEPING_COLUMNS as $keeping) {
			if (in_array($keeping, $columns, true) === true) {
				$qb->andWhere($qb->expr()->isNull($keeping));
			}
		}
	}//end keepRowsWithValueIn()

}//end class
