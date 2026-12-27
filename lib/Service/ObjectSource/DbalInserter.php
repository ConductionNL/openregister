<?php

/**
 * Runs the INSERT of a create on a database source and answers the new id.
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
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;

/**
 * The INSERT path of the database object source, kept apart from the provider
 * that opens the table and checks the payload: a composite key is taken from
 * the payload, a supplied key wins, PostgreSQL reads a generated key through
 * RETURNING and other platforms through the last insert id.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalInserter {

	/**
	 * Constructor.
	 *
	 * @param DbalSourceConfig $config The readers of the source's config block.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DbalSourceConfig $config,
	) {
	}//end __construct()

	/**
	 * Execute the INSERT and return the new object id (or null for no-PK tables).
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return string|null The new object id, or null when the table has no primary key.
	 *
	 * @throws DbalException On any driver error (translated by the caller).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function executeInsert(DbalTarget $target, array $values): ?string {
		$idColumns = $this->config->idColumns(config: $target->ref->config);

		// Composite key: every part must be supplied; the id is derived from the payload.
		if (count($idColumns) > 1) {
			return $this->insertComposite(target: $target, values: $values);
		}

		if (($idColumns[0] ?? null) === null) {
			$this->insertRow(target: $target, values: $values);
			return null;
		}

		return $this->insertKeyed(target: $target, values: $values);
	}//end executeInsert()

	/**
	 * Insert into a composite-key table; every key part must be in the payload.
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return string The separator-joined object id.
	 *
	 * @throws DbalWriteException When a key part is missing (400).
	 * @throws DbalException On any driver error (translated by the caller).
	 */
	private function insertComposite(DbalTarget $target, array $values): string {
		$parts = [];
		foreach ($this->config->idColumns(config: $target->ref->config) as $idColumn) {
			if (isset($values[$idColumn]) === false) {
				throw new DbalWriteException(
					sprintf('Composite-key inserts must supply every key column; "%s" is missing.', $idColumn),
					400
				);
			}

			$parts[] = (string)$values[$idColumn];
		}

		$this->insertRow(target: $target, values: $values);
		return implode(DatabaseIntrospectionService::COMPOSITE_ID_SEPARATOR, $parts);
	}//end insertComposite()

	/**
	 * Insert into a single-key table and return the key, supplied or generated.
	 *
	 * @param DbalTarget           $target The opened single-key table.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return string The new object id.
	 *
	 * @throws DbalException On any driver error (translated by the caller).
	 */
	private function insertKeyed(DbalTarget $target, array $values): string {
		$idColumn = $this->config->idColumns(config: $target->ref->config)[0];

		// Caller-supplied primary key wins (no generation round-trip needed).
		if (isset($values[$idColumn]) === true) {
			$this->insertRow(target: $target, values: $values);
			return (string)$values[$idColumn];
		}

		// PostgreSQL: RETURNING is the only reliable generated-key retrieval.
		if ($target->connection->getDatabasePlatform() instanceof PostgreSQLPlatform === true) {
			return $this->insertReturning(target: $target, values: $values);
		}

		$this->insertRow(target: $target, values: $values);
		return (string)$target->connection->lastInsertId();
	}//end insertKeyed()

	/**
	 * Insert with `RETURNING` the generated key (PostgreSQL).
	 *
	 * @param DbalTarget           $target The opened single-key table.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return string The generated key.
	 *
	 * @throws DbalException On any driver error (translated by the caller).
	 */
	private function insertReturning(DbalTarget $target, array $values): string {
		$connection = $target->connection;
		$quoted = $this->quoteColumns(connection: $connection, values: $values);
		$params = array_values($quoted);

		$sql = sprintf(
			'INSERT INTO %s (%s) VALUES (%s) RETURNING %s',
			$this->quote(connection: $connection, identifier: $this->config->table(config: $target->ref->config)),
			implode(', ', array_keys($quoted)),
			implode(', ', array_fill(0, count($params), '?')),
			$this->quote(connection: $connection, identifier: $this->config->idColumns(config: $target->ref->config)[0])
		);

		$newId = $connection->fetchOne($sql, $params);
		return (string)$newId;
	}//end insertReturning()

	/**
	 * Insert one row with platform-quoted table and column names.
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return void
	 *
	 * @throws DbalException On any driver error (translated by the caller).
	 */
	private function insertRow(DbalTarget $target, array $values): void {
		$connection = $target->connection;
		$connection->insert(
			$this->quote(connection: $connection, identifier: $this->config->table(config: $target->ref->config)),
			$this->quoteColumns(connection: $connection, values: $values)
		);
	}//end insertRow()

	/**
	 * Quote the column keys of a value map for Connection::insert().
	 *
	 * @param Connection $connection The DBAL connection.
	 * @param array<string, mixed> $values The column => value map.
	 *
	 * @return array<string, mixed> The map with platform-quoted column keys.
	 *
	 * @spec exclude Private quoting helper; behaviour covered by the insert/update tests.
	 */
	private function quoteColumns(Connection $connection, array $values): array {
		$quoted = [];
		foreach ($values as $column => $value) {
			$quoted[$this->quote(connection: $connection, identifier: (string)$column)] = $value;
		}

		return $quoted;
	}//end quoteColumns()

	/**
	 * Quote a SQL identifier through the connection's platform.
	 *
	 * @param Connection $connection The DBAL connection.
	 * @param string     $identifier The raw identifier.
	 *
	 * @return string The quoted identifier.
	 */
	private function quote(Connection $connection, string $identifier): string {
		return $connection->getDatabasePlatform()->quoteIdentifier($identifier);
	}//end quote()
}//end class
