<?php

/**
 * Runs the key-predicated UPDATE and DELETE of a database source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * The row-write statements of the database object source, kept apart from the
 * provider that opens the table and re-reads the result: an update writes the
 * payload minus the key columns, and both an update and a delete are limited
 * to the row the (possibly composite) object id addresses.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalRowWriter {

	/**
	 * Build the writer.
	 *
	 * @param DbalSourceConfig $config  Reads the table and key columns from the config block.
	 * @param DbalWritePayload $payload Checks the payload and translates driver errors.
	 */
	public function __construct(
		private readonly DbalSourceConfig $config,
		private readonly DbalWritePayload $payload,
	) {
	}//end __construct()

	/**
	 * The column values an update writes: the payload minus the key columns, never empty.
	 *
	 * @param array<string, mixed> $data   The validated object data.
	 * @param DbalTarget           $target The opened table (scalar columns and key columns).
	 *
	 * @return array<string, mixed> The column => value map to write.
	 *
	 * @throws DbalWriteException When the payload names a non-column property or nothing writable (400).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function updateValues(array $data, DbalTarget $target): array {
		$values = $this->payload->writeValues(data: $data, columns: $target->columns);

		// Primary-key columns are the row's identity — never updatable.
		foreach ($this->config->idColumns(config: $target->ref->config) as $idColumn) {
			unset($values[$idColumn]);
		}

		if ($values === []) {
			throw new DbalWriteException('The update contains no writable columns.', 400);
		}

		return $values;
	}//end updateValues()

	/**
	 * Execute the key-predicated UPDATE and return the affected row count.
	 *
	 * @param DbalTarget           $target The opened table; its reference carries the id.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return int The affected row count.
	 *
	 * @throws DbalWriteException On a malformed composite id or a driver error.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function executeUpdate(DbalTarget $target, array $values): int {
		$connection = $target->connection;
		try {
			$qb = $connection->createQueryBuilder()->update($this->table(target: $target));
			foreach ($values as $column => $value) {
				$qb->set($this->quote(connection: $connection, identifier: (string)$column), $qb->createNamedParameter($value));
			}

			$this->whereRowId(qb: $qb, target: $target);
			return (int)$qb->executeStatement();
		} catch (DbalException $e) {
			throw $this->payload->translateWriteError(exception: $e);
		}
	}//end executeUpdate()

	/**
	 * Execute the key-predicated DELETE (a hard delete) and return the affected row count.
	 *
	 * @param DbalTarget $target The opened table; its reference carries the id.
	 *
	 * @return int The affected row count.
	 *
	 * @throws DbalWriteException On a malformed composite id or a driver error.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function executeDelete(DbalTarget $target): int {
		try {
			$qb = $target->connection->createQueryBuilder()->delete($this->table(target: $target));
			$this->whereRowId(qb: $qb, target: $target);
			return (int)$qb->executeStatement();
		} catch (DbalException $e) {
			throw $this->payload->translateWriteError(exception: $e);
		}
	}//end executeDelete()

	/**
	 * Restrict a write statement to the row its target's reference addresses.
	 *
	 * @param QueryBuilder $qb     The UPDATE or DELETE builder (mutated).
	 * @param DbalTarget   $target The opened table; its reference carries the id.
	 *
	 * @return void
	 *
	 * @throws DbalWriteException When the id does not match the composite key shape (400).
	 */
	private function whereRowId(QueryBuilder $qb, DbalTarget $target): void {
		$pairs = $this->payload->writeIdPairs(
			idColumns: $this->config->idColumns(config: $target->ref->config),
			id: (string)$target->ref->id
		);
		(new DbalStatement(qb: $qb, connection: $target->connection))->andEquals(pairs: $pairs);
	}//end whereRowId()

	/**
	 * The quoted backing table of a target.
	 *
	 * @param DbalTarget $target The opened table.
	 *
	 * @return string The platform-quoted table name.
	 */
	private function table(DbalTarget $target): string {
		return $this->quote(connection: $target->connection, identifier: $this->config->table(config: $target->ref->config));
	}//end table()

	/**
	 * Quote an identifier for the connection's platform.
	 *
	 * @param Connection $connection The connection.
	 * @param string     $identifier The table or column name.
	 *
	 * @return string The quoted identifier.
	 */
	private function quote(Connection $connection, string $identifier): string {
		return $connection->getDatabasePlatform()->quoteIdentifier($identifier);
	}//end quote()
}//end class
