<?php

/**
 * Builds the SELECT statements of a database source: find, list, count and the FROM clause.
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
use Doctrine\DBAL\Query\QueryBuilder;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard;
use OCA\OpenRegister\Service\Dbal\ReadOnlyReadScope;
use OCA\OpenRegister\Db\MagicMapper\QueryLimit;

/**
 * The SELECT side of the database object source, kept apart from the provider
 * that connects, runs the statements and maps the rows: it selects the scalar
 * columns from a table or from a guarded query-backed definition, limits a find
 * to the addressed row, applies a list's filters, sort and bounded page, and
 * builds the matching COUNT.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalSelectStatements {

	/**
	 * Hard cap on rows returned by a single findAll() for a NUMERIC limit.
	 *
	 * An explicit unlimited (`limit=false`) bypasses it; an oversized number
	 * does not. See {@see \OCA\OpenRegister\Db\MagicMapper\QueryLimit}.
	 *
	 * @var int
	 */
	private const MAX_RESULTS = 1000;

	/**
	 * Default page size when the query does not request a limit.
	 *
	 * @var int
	 */
	private const DEFAULT_LIMIT = 200;

	/**
	 * Alias for the derived table wrapping a query-backed schema's definition
	 * (`FROM (<query>) <alias>`). Distinctive to avoid colliding with any table
	 * alias that appears inside the query definition itself.
	 *
	 * @var string
	 */
	private const DERIVED_ALIAS = 'or_src';

	/**
	 * Build the statement builder.
	 *
	 * @param DbalSourceConfig   $config     Reads the table, key columns and filterable columns from the config block.
	 * @param ReadOnlyQueryGuard $queryGuard Refuses a query-backed schema's SQL that is not a single read (design D-1).
	 */
	public function __construct(
		private readonly DbalSourceConfig $config,
		private readonly ReadOnlyQueryGuard $queryGuard,
	) {
	}//end __construct()

	/**
	 * The statement that selects the one row whose key matches the reference's id.
	 *
	 * @param DbalTarget $target The opened table; its reference carries the id.
	 *
	 * @return QueryBuilder The statement.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function findStatement(DbalTarget $target): QueryBuilder {
		$qb = $this->baseSelect(target: $target);
		$pairs = $this->config->idPairs(idColumns: $this->config->idColumns(config: $target->ref->config), id: (string)$target->ref->id);
		(new DbalStatement(qb: $qb, connection: $target->connection))->andEquals(pairs: $pairs);
		$qb->setMaxResults(1);

		return $qb;
	}//end findStatement()

	/**
	 * The statement that selects one page of filtered, sorted rows.
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $query  Query (filters/search/sort/limit/offset).
	 *
	 * @return QueryBuilder The statement.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function listStatement(DbalTarget $target, array $query): QueryBuilder {
		$qb = $this->baseSelect(target: $target);
		$clauses = $this->listClauses(target: $target, qb: $qb);
		$clauses->filter(query: $query);
		$clauses->sort(query: $query, columns: $target->columns);

		$qb->setMaxResults($this->limit(query: $query));
		$qb->setFirstResult(max(0, (int)($query['offset'] ?? 0)));

		return $qb;
	}//end listStatement()

	/**
	 * The `SELECT COUNT(*)` statement with the list's WHERE predicate.
	 *
	 * @param DbalTarget           $target The opened table.
	 * @param array<string, mixed> $query  Query (filters/search).
	 *
	 * @return QueryBuilder The statement.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function countStatement(DbalTarget $target, array $query): QueryBuilder {
		$qb = $target->connection->createQueryBuilder();
		$qb->select('COUNT(*)')->from($this->fromExpression(connection: $target->connection, config: $target->ref->config));
		$this->listClauses(target: $target, qb: $qb)->filter(query: $query);

		return $qb;
	}//end countStatement()

	/**
	 * The FROM expression for a read query: a quoted base-table identifier, or a
	 * `(<query>) src` derived table when the schema is query-backed.
	 *
	 * The query definition is emitted verbatim as a sub-select (DBAL's
	 * QueryBuilder::from() does not quote a raw expression), so it MUST be
	 * trusted config authored by an administrator — never request input. It is
	 * read-only: writes are rejected in {@see refuseReadOnlySchema()}.
	 *
	 * @param Connection $connection The DBAL connection.
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return string The FROM expression (quoted table, or aliased sub-select).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReadOnlyReadScope is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function fromExpression(Connection $connection, array $config): string {
		if ($this->config->isQueryBacked(config: $config) === true) {
			$sql = trim((string)$config['query']);
			try {
				$this->queryGuard->assert(sql: $sql, platform: ReadOnlyReadScope::platformName(connection: $connection));
			} catch (InvalidArgumentException $e) {
				throw new DbalObjectSourceException('The query of this schema was refused: ' . $e->getMessage(), 422, $e);
			}

			return '(' . rtrim($sql, "; \t\n\r") . ') ' . self::DERIVED_ALIAS;
		}

		return $this->quote(connection: $connection, identifier: $this->config->table(config: $config));
	}//end fromExpression()

	/**
	 * Build a `SELECT <cols> FROM <source>` query with quoted identifiers.
	 *
	 * The FROM source is a quoted base table, or a `(<query>) src` derived table
	 * for a query-backed schema (see {@see fromExpression()}).
	 *
	 * @param DbalTarget $target The opened table; its scalar columns are selected.
	 *
	 * @return QueryBuilder The query builder.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function baseSelect(DbalTarget $target): QueryBuilder {
		$connection = $target->connection;
		$qb = $connection->createQueryBuilder();

		$selects = [];
		foreach ($target->columns as $column) {
			$selects[] = $this->quote(connection: $connection, identifier: $column);
		}

		if ($selects === []) {
			$selects = ['*'];
		}

		$qb->select(...$selects)->from($this->fromExpression(connection: $connection, config: $target->ref->config));

		return $qb;
	}//end baseSelect()

	/**
	 * The filter, search and sort clauses of one statement on an opened table.
	 *
	 * @param DbalTarget   $target The opened table.
	 * @param QueryBuilder $qb     The statement's query builder.
	 *
	 * @return DbalListClauses
	 */
	private function listClauses(DbalTarget $target, QueryBuilder $qb): DbalListClauses {
		return new DbalListClauses(
			statement: new DbalStatement(qb: $qb, connection: $target->connection),
			filterable: $this->config->filterableColumns(columns: $target->columns, config: $target->ref->config)
		);
	}//end listClauses()

	/**
	 * The effective row limit for a findAll(), clamped to the hard cap.
	 *
	 * @param array<string, mixed> $query The OR query.
	 *
	 * @return int The clamped limit.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function limit(array $query): ?int {
		// An ABSENT limit still takes this provider's default. That is the one
		// place the default belongs: these queries run against a FOREIGN
		// database over which this app has no operational control, so a caller
		// that says nothing gets a bounded page rather than that database's
		// entire table.
		if (array_key_exists('limit', $query) === false) {
			return self::DEFAULT_LIMIT;
		}

		// An EXPLICIT unlimited is honoured, and is no longer rewritten into
		// the default. This is the only way past the bound, and it has to be
		// asked for by name.
		$limit = QueryLimit::normalise(limit: $query['limit']);
		if ($limit === null) {
			return null;
		}

		// A NUMERIC limit is still capped. The cap is a deliberate protection
		// (objects-crud: "List page size is bounded by a hard maximum") and it
		// matters more here than anywhere else: this provider queries a FOREIGN
		// database, so an accidental `limit=1000000` spends someone else's
		// resources.
		return min($limit, self::MAX_RESULTS);
	}//end limit()

	/**
	 * Quote a SQL identifier through the connection's platform.
	 *
	 * @param Connection $connection The DBAL connection.
	 * @param string $identifier The raw identifier.
	 *
	 * @return string The quoted identifier.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function quote(Connection $connection, string $identifier): string {
		return $connection->getDatabasePlatform()->quoteIdentifier($identifier);
	}//end quote()
}//end class
