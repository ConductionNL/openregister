<?php

/**
 * DutchColumnCatalogue
 *
 * Reads the instance's own information_schema for the Dutch-to-English
 * column migration: the openregister shard tables and a table's columns.
 * A read that fails is logged and answers an empty list.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

use OCP\DB\IPreparedStatement;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The information_schema reads of RenameDutchColumns.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */
final class DutchColumnCatalogue {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every table name containing the openregister shard marker.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public function openRegisterTableNames(): array {
		try {
			$stmt = $this->executed(
				sql: 'SELECT table_name FROM information_schema.tables WHERE table_name LIKE :pattern AND table_schema = ' . $this->currentSchemaFunction(),
				bindings: ['pattern' => '%openregister\_table\_%']
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not list tables; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->namesIn(stmt: $stmt, column: 'table_name');
	}//end openRegisterTableNames()

	/**
	 * List the column names of a table.
	 *
	 * @param string $table Table name.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public function columnsOf(string $table): array {
		try {
			$stmt = $this->executed(
				sql: 'SELECT column_name FROM information_schema.columns WHERE table_name = :table AND table_schema = ' . $this->currentSchemaFunction(),
				bindings: ['table' => $table]
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not read columns; skipping table.',
				['table' => $table, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->namesIn(stmt: $stmt, column: 'column_name');
	}//end columnsOf()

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
	private function namesIn(IPreparedStatement $stmt, string $column): array {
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
