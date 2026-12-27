<?php

/**
 * Narrows a query by its related-row filters.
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

use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Turns each related-row filter into an EXISTS clause on the query.
 *
 * 🔑 IT REFUSES RATHER THAN DROPS. A schema nobody can name, or one the caller
 * may not read, ends the query: skipping either would widen the answer, and
 * wider is the direction that discloses.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowFilterApply {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowFilterReading  $reading    Reads the blocks.
	 * @param RelatedRowSchemaResolver $resolver   Resolves schemas and registers.
	 * @param RelatedRowSubqueries     $subqueries Builds the SQL.
	 * @param RelatedRowRuns           $runs       Starts a pass.
	 * @param RelatedRowAccess         $access     The related-row read check.
	 */
	public function __construct(
		private readonly RelatedRowFilterReading $reading,
		private readonly RelatedRowSchemaResolver $resolver,
		private readonly RelatedRowSubqueries $subqueries,
		private readonly RelatedRowRuns $runs,
		private readonly RelatedRowAccess $access,
	) {
	}//end __construct()

	/**
	 * Narrow a query by every related-row block it carries.
	 *
	 * @param RelatedRowFilterTarget $target The query and the register it lists.
	 * @param array<mixed>           $query  The search query.
	 * @param Schema|null            $schema The schema being queried.
	 *
	 * @return int How many clauses were applied.
	 */
	public function apply(RelatedRowFilterTarget $target, array $query, ?Schema $schema = null): int {
		$filters = $this->reading->filters(query: $query, schema: $schema, register: $target->register);
		if ($filters === []) {
			return 0;
		}

		$run = $this->runs->run(target: $target);
		$this->reading->callerMistake(read: fn (): array => $this->applyEach(run: $run, filters: $filters));

		return $run->applied;
	}//end apply()

	/**
	 * Apply each filter.
	 *
	 * @param RelatedRowApplyRun     $run     The pass.
	 * @param list<RelatedRowFilter> $filters The filters.
	 *
	 * @return list<RelatedRowFilter>
	 */
	private function applyEach(RelatedRowApplyRun $run, array $filters): array {
		foreach ($filters as $filter) {
			$this->applyOne(run: $run, filter: $filter);
		}

		return $filters;
	}//end applyEach()

	/**
	 * Apply one filter as an EXISTS clause.
	 *
	 * @param RelatedRowApplyRun $run    The pass.
	 * @param RelatedRowFilter   $filter The filter.
	 *
	 * @return void
	 */
	private function applyOne(RelatedRowApplyRun $run, RelatedRowFilter $filter): void {
		$alias = sprintf('rel%d', $run->applied);
		$run->applied++;
		$schema   = $this->resolver->resolveSchema(name: $filter->schema);
		$register = $this->resolver->registerFor(current: $run->register, filter: $filter);
		$relatedTable = $this->subqueries->tableName(register: $register, schema: $schema);

		if ($this->subqueries->matchesNothing(run: $run, schema: $schema, register: $register) === true) {
			return;
		}

		$this->access->assertReadable(filter: $filter, schema: $schema);

		$scope  = ($run->organisationScopeFor)($schema, $register->getId());
		$source = new RelatedRowSource(schema: $schema, tableName: $relatedTable, alias: $alias, scope: $scope);
		$rendered = (new RelatedRowExistsClause())->render(filter: $filter, subquery: $this->subqueries->subquery(run: $run, source: $source));
		$this->addClause(qb: $run->qb, rendered: $rendered);
	}//end applyOne()

	/**
	 * Add a rendered clause and its parameters to the query.
	 *
	 * @param IQueryBuilder                                     $qb       The query.
	 * @param array{sql: string, parameters: array<string, mixed>} $rendered The clause.
	 *
	 * @return void
	 */
	private function addClause(IQueryBuilder $qb, array $rendered): void {
		foreach ($rendered['parameters'] as $name => $value) {
			$qb->setParameter($name, $value);
		}

		$qb->andWhere($qb->createFunction($rendered['sql']));
	}//end addClause()
}//end class
