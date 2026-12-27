<?php

/**
 * Runs the find, list and count reads of a database source and counts their outcome.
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

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Query\QueryBuilder;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;
use Psr\Log\LoggerInterface;

/**
 * The read side of the database object source, kept apart from the provider
 * that opens the table and maps the rows: every read runs inside the
 * read-only scope when the schema is query-backed (design D-2), counts its
 * outcome on the source's breaker, and turns a driver error into a sanitized
 * 502.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalRowReader {

	/**
	 * Tells a query-backed schema from a table. It holds no state, so the reader builds it.
	 *
	 * @var DbalSourceConfig
	 */
	private readonly DbalSourceConfig $config;

	/**
	 * Build the reader.
	 *
	 * @param DbalSelectStatements $selects   Builds the find, list and count SELECTs.
	 * @param DbalSourceConnector  $connector Counts each read's outcome on the source's breaker.
	 * @param ReadOnlyReadScope    $readScope Runs a query-backed read read-only with a statement timeout.
	 * @param LoggerInterface      $logger    Logs a failed read.
	 */
	public function __construct(
		private readonly DbalSelectStatements $selects,
		private readonly DbalSourceConnector $connector,
		private readonly ReadOnlyReadScope $readScope,
		private readonly LoggerInterface $logger,
	) {
		$this->config = new DbalSourceConfig();
	}//end __construct()

	/**
	 * Read the one row whose key matches the reference's object id.
	 *
	 * @param DbalTarget $target The opened table; its reference carries the id
	 *                           (composite ids are separator-joined).
	 *
	 * @return array<string, mixed>|false The row, or false when none matches.
	 *
	 * @throws DbalObjectSourceException When the query fails (502).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function findRow(DbalTarget $target): array|false {
		return $this->counted(
			target: $target,
			operation: 'find',
			statement: fn (): QueryBuilder => $this->selects->findStatement(target: $target),
			fetch: static fn (QueryBuilder $qb): array|false => $qb->executeQuery()->fetchAssociative()
		);
	}//end findRow()

	/**
	 * Read one page of filtered, sorted rows.
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $query  Query (filters/search/sort/limit/offset).
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @throws DbalObjectSourceException When the query fails (502).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function listRows(DbalTarget $target, array $query): array {
		return $this->counted(
			target: $target,
			operation: 'findAll',
			statement: fn (): QueryBuilder => $this->selects->listStatement(target: $target, query: $query),
			fetch: static fn (QueryBuilder $qb): array => $qb->executeQuery()->fetchAllAssociative()
		);
	}//end listRows()

	/**
	 * `SELECT COUNT(*)` with the list's WHERE predicate.
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $query  Query (filters/search).
	 *
	 * @return int The number of matching rows.
	 *
	 * @throws DbalObjectSourceException When the query fails (502).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function countRows(DbalTarget $target, array $query): int {
		return (int)$this->counted(
			target: $target,
			operation: 'count',
			statement: fn (): QueryBuilder => $this->selects->countStatement(target: $target, query: $query),
			fetch: static fn (QueryBuilder $qb): mixed => $qb->executeQuery()->fetchOne()
		);
	}//end countRows()

	/**
	 * Run one read on an opened table; a query-backed schema's read runs
	 * read-only with a statement timeout and is rolled back (design D-2).
	 *
	 * @param DbalTarget $target The opened table.
	 * @param callable   $read   The read.
	 *
	 * @return mixed What the read returns.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function readThrough(DbalTarget $target, callable $read): mixed {
		if ($this->config->isQueryBacked(config: $target->ref->config) === false) {
			return $read();
		}

		return $this->readScope->run(connection: $target->connection, read: $read);
	}//end readThrough()

	/**
	 * Build and run a statement, count its outcome on the breaker, and turn a driver error into a 502.
	 *
	 * @param DbalTarget $target    The opened table.
	 * @param string     $operation The operation named in the log line.
	 * @param callable   $statement Builds the statement.
	 * @param callable   $fetch     Runs the statement and fetches its result.
	 *
	 * @return mixed What the fetch returned.
	 *
	 * @throws DbalObjectSourceException When the query fails (502).
	 */
	private function counted(DbalTarget $target, string $operation, callable $statement, callable $fetch): mixed {
		try {
			$qb     = $statement();
			$result = $this->readThrough(target: $target, read: static fn (): mixed => $fetch($qb));
		} catch (DbalException $e) {
			$this->connector->countOutcome(connection: $target->connection, failed: true);
			$this->logger->warning('[ObjectSource:dbal-source] query failed for ' . $operation . ': ' . $e->getMessage());
			throw new DbalObjectSourceException('The external database returned an error.', 502, $e);
		}

		$this->connector->countOutcome(connection: $target->connection, failed: false);
		return $result;
	}//end counted()
}//end class
