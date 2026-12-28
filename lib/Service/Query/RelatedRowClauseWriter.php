<?php

/**
 * Writes a related-row filter onto the query as an EXISTS clause.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Turns parsed related-row filters into SQL on the outer query.
 *
 * Each filter becomes one EXISTS clause over the related schema's table, with
 * the related schema's own access predicate inside it. A related table that
 * does not exist yet matches nothing, so the query answers nothing rather than
 * the unfiltered set.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class RelatedRowClauseWriter {

	/**
	 * The lookups, the access rules, the resolver and the subquery builder.
	 *
	 * @param RelatedRowLookups $lookups The register/schema-to-table resolver.
	 * @param RelatedRowAccess  $access  The access rules for the related rows.
	 * @param RelatedRowTargets $targets The schema and register resolver.
	 * @param RelatedRowSql     $sql     The run and subquery builder.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly RelatedRowAccess $access,
		private readonly RelatedRowTargets $targets,
		private readonly RelatedRowSql $sql,
	) {
	}//end __construct()

	/**
	 * Write every filter onto the run's query.
	 *
	 * @param RelatedRowApplyRun     $run     The run.
	 * @param list<RelatedRowFilter> $filters The filters.
	 *
	 * @return list<RelatedRowFilter> The filters, unchanged.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function applyAll(RelatedRowApplyRun $run, array $filters): array {
		foreach ($filters as $filter) {
			$this->applyOne(run: $run, filter: $filter);
		}

		return $filters;
	}//end applyAll()

	/**
	 * Write one filter onto the run's query.
	 *
	 * @param RelatedRowApplyRun $run    The run.
	 * @param RelatedRowFilter   $filter The filter.
	 *
	 * @return void
	 */
	private function applyOne(RelatedRowApplyRun $run, RelatedRowFilter $filter): void {
		$alias = sprintf('rel%d', $run->applied);
		$run->applied++;
		$schema       = $this->targets->resolveSchema(name: $filter->schema);
		$register     = $this->targets->registerFor(outer: $run->register, filter: $filter);
		$relatedTable = $this->lookups->tableHandler->getTableNameForRegisterSchema(register: $register, schema: $schema);

		if ($this->matchesNothing(run: $run, schema: $schema, register: $register) === true) {
			return;
		}

		$this->access->assertReadable(filter: $filter, schema: $schema);

		$scope    = ($run->organisationScopeFor)($schema, $register->getId());
		$source   = new RelatedRowSource(schema: $schema, tableName: $relatedTable, alias: $alias, scope: $scope);
		$rendered = (new RelatedRowExistsClause())->render(filter: $filter, subquery: $this->sql->subquery(run: $run, source: $source));
		self::addClause(qb: $run->qb, rendered: $rendered);
	}//end applyOne()

	/**
	 * Make the query match nothing when the related table does not exist yet.
	 *
	 * @param RelatedRowApplyRun $run      The run.
	 * @param Schema             $schema   The related schema.
	 * @param Register           $register The register it lives in.
	 *
	 * @return bool True when the table is missing and the query now matches nothing.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function matchesNothing(RelatedRowApplyRun $run, Schema $schema, Register $register): bool {
		if ($this->lookups->tableHandler->existsTableForRegisterSchema(register: $register, schema: $schema) === true) {
			return false;
		}

		$run->qb->andWhere($run->qb->createFunction('1 = 0'));
		return true;
	}//end matchesNothing()

	/**
	 * Add a rendered clause and its parameters to the query.
	 *
	 * @param IQueryBuilder                                   $qb       The query.
	 * @param array{sql: string, parameters: array<mixed>} $rendered The rendered clause.
	 *
	 * @return void
	 */
	private static function addClause(IQueryBuilder $qb, array $rendered): void {
		foreach ($rendered['parameters'] as $name => $value) {
			$qb->setParameter($name, $value);
		}

		$qb->andWhere($qb->createFunction($rendered['sql']));
	}//end addClause()
}//end class
