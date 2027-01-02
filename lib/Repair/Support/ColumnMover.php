<?php

/**
 * ColumnMover: rename or back-fill one column of a shard table.
 *
 * Shared by the repair steps that move stored values from a Dutch column to its
 * English one. A failed statement is logged under the step's label and swallowed,
 * so an upgrade never aborts over a column that keeps its old name.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

use OCP\DB\Exception;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Renames a column, or copies it into an empty English column that already exists.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */
final class ColumnMover {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection.
	 * @param LoggerInterface $logger Logger.
	 * @param string          $label  The repair step's name, prefixed to its log lines.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly string $label,
	) {
	}//end __construct()

	/**
	 * Rename the old column to the new one.
	 *
	 * @param ColumnMove $move The table, the old column and the new column.
	 *
	 * @return string|null 'renamed', or null when the statement failed.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public function rename(ColumnMove $move): ?string {
		$sql = 'ALTER TABLE ' . $this->quote(identifier: $move->table) . ' RENAME COLUMN '
			. $this->quote(identifier: $move->old) . ' TO ' . $this->quote(identifier: $move->new);
		if ($this->exec(sql: $sql) === true) {
			return 'renamed';
		}

		return null;
	}//end rename()

	/**
	 * Copy the old column into the new one where the new one is still empty.
	 *
	 * @param ColumnMove $move The table, the old column and the new column.
	 *
	 * @return string|null 'copied', or null when the statement failed.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public function backfill(ColumnMove $move): ?string {
		$qNew = $this->quote(identifier: $move->new);
		$qOld = $this->quote(identifier: $move->old);
		$sql = 'UPDATE ' . $this->quote(identifier: $move->table) . ' SET ' . $qNew . ' = ' . $qOld
			. ' WHERE ' . $qNew . ' IS NULL AND ' . $qOld . ' IS NOT NULL';
		if ($this->exec(sql: $sql) === true) {
			return 'copied';
		}

		return null;
	}//end backfill()

	/**
	 * Execute one statement, logging and swallowing failure.
	 *
	 * @param string $sql The statement.
	 *
	 * @return bool Whether it succeeded.
	 */
	private function exec(string $sql): bool {
		try {
			$this->db->executeStatement($sql);
			return true;
		} catch (Exception $e) {
			$this->logger->warning(
				$this->label . ': statement failed; leaving the column as it was.',
				['sql' => $sql, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end exec()

	/**
	 * Quote an identifier for the active platform.
	 *
	 * @param string $identifier Table or column name.
	 *
	 * @return string
	 */
	private function quote(string $identifier): string {
		return $this->db->getDatabasePlatform()->quoteSingleIdentifier($identifier);
	}//end quote()
}//end class
