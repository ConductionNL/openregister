<?php

/**
 * OpenRegister SparqlPlanner
 *
 * Compiles a parsed SPARQL query pattern to a magic-engine plan.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Service\Sparql\IriResolver;

/**
 * Compiles the algebra of a parsed query (QueryParser) to a `MagicQueryPlan` that
 * `MagicMapper::executePlan()` runs with the caller's access rules inside every scan (design
 * section 3.1). The planner writes no access predicate and no SQL: row access is the engine's,
 * property access is the caller-filtered predicate map in each `PlannerSchema`.
 *
 * This is the pattern-resolution part (task F.1): the dataset restriction, basic graph patterns,
 * FILTER comparisons, projection and DISTINCT. Other algebra nodes answer `unsupported_feature`
 * until their tasks land.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class SparqlPlanner {

	/**
	 * Restricts the schemas to the query's dataset.
	 *
	 * @var DatasetRestriction
	 */
	private readonly DatasetRestriction $dataset;

	/**
	 * Resolves basic graph patterns.
	 *
	 * @var BgpPlanner
	 */
	private readonly BgpPlanner $patterns;

	/**
	 * Turns FILTER comparisons into conditions.
	 *
	 * @var FilterConditions
	 */
	private readonly FilterConditions $filters;

	/**
	 * Create the planner.
	 *
	 * @param IriResolver $iris Turns register and thing IRIs into slugs and rows.
	 */
	public function __construct(IriResolver $iris) {
		$this->dataset  = new DatasetRestriction(iris: $iris);
		$this->patterns = new BgpPlanner(iris: $iris);
		$this->filters  = new FilterConditions();
	}//end __construct()

	/**
	 * Plan a parsed query for the caller.
	 *
	 * @param array<string,mixed> $query         The parsed query (`form`, `dataset`, `algebra`).
	 * @param list<PlannerSchema> $schemas       The schemas the caller may read, with the caller's predicate maps.
	 * @param string|null         $routeRegister The register of a register-scoped route.
	 *
	 * @return PlannedQuery
	 *
	 * @throws SparqlPlanningException For an unknown graph or a feature the engine cannot run yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function plan(array $query, array $schemas, ?string $routeRegister=null): PlannedQuery {
		$schemas = $this->dataset->restrict(schemas: $schemas, dataset: ($query['dataset'] ?? []), routeRegister: $routeRegister);

		return $this->node(algebra: $query['algebra'], schemas: $schemas);
	}//end plan()

	/**
	 * Plan one algebra node.
	 *
	 * @param array<string,mixed> $algebra The node.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return PlannedQuery
	 *
	 * @throws SparqlPlanningException For a node the engine cannot run yet.
	 */
	private function node(array $algebra, array $schemas): PlannedQuery {
		return match ($algebra['op'] ?? '') {
			'project' => $this->projected(algebra: $algebra, schemas: $schemas),
			'distinct' => self::wrapped(planned: $this->node(algebra: $algebra['pattern'], schemas: $schemas), distinct: true),
			'reduced' => $this->node(algebra: $algebra['pattern'], schemas: $schemas),
			'filter', 'bgp' => $this->pattern(algebra: $algebra, schemas: $schemas),
			default => throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'the '.($algebra['op'] ?? '?').' node'
			),
		};
	}//end node()

	/**
	 * A basic graph pattern under zero or more filters.
	 *
	 * @param array<string,mixed> $algebra The `bgp` or `filter` node.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return PlannedQuery
	 */
	private function pattern(array $algebra, array $schemas): PlannedQuery {
		$filters = [];
		while ($algebra['op'] === 'filter') {
			$filters[] = $algebra['expr'];
			$algebra   = $algebra['pattern'];
		}

		if ($algebra['op'] !== 'bgp') {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'a FILTER over the '.$algebra['op'].' node'
			);
		}

		$planned = $this->patterns->plan(triples: $algebra['triples'], schemas: $schemas);
		if ($planned === null) {
			return new PlannedQuery(plan: null);
		}

		$conditions = $planned->conditions;
		foreach ($filters as $filter) {
			$conditions = $this->filters->add(expression: $filter, variables: $planned->variables, conditions: $conditions);
			if ($conditions === null) {
				return new PlannedQuery(plan: null);
			}
		}

		$root = $planned->root;
		if ($conditions !== []) {
			$root = new Filter(input: $root, condition: $conditions);
		}

		return new PlannedQuery(plan: new MagicQueryPlan(root: $root), variables: self::named(variables: $planned->variables));
	}//end pattern()

	/**
	 * A projection to the selected variables.
	 *
	 * SELECT * (no variable list) keeps every named variable.
	 *
	 * @param array<string,mixed> $algebra The `project` node.
	 * @param list<PlannerSchema> $schemas The dataset.
	 *
	 * @return PlannedQuery
	 */
	private function projected(array $algebra, array $schemas): PlannedQuery {
		$planned = $this->node(algebra: $algebra['pattern'], schemas: $schemas);
		if ($algebra['vars'] === null) {
			return $planned;
		}

		$kept = [];
		foreach ($algebra['vars'] as $var) {
			if (isset($planned->variables[(string) $var]) === true) {
				$kept[(string) $var] = $planned->variables[(string) $var];
			}
		}

		if ($planned->plan === null) {
			return new PlannedQuery(plan: null, variables: $kept);
		}

		return new PlannedQuery(plan: new MagicQueryPlan(root: new Project(input: $planned->plan->root, columns: array_values($kept))), variables: $kept);
	}//end projected()

	/**
	 * A planned query under DISTINCT.
	 *
	 * @param PlannedQuery $planned  The query.
	 * @param bool         $distinct Whether to wrap it.
	 *
	 * @return PlannedQuery
	 */
	private static function wrapped(PlannedQuery $planned, bool $distinct): PlannedQuery {
		if ($planned->plan === null || $distinct === false) {
			return $planned;
		}

		return new PlannedQuery(plan: new MagicQueryPlan(root: new Distinct(input: $planned->plan->root)), variables: $planned->variables);
	}//end wrapped()

	/**
	 * The named variables, without their `?`; blank nodes are not visible in results.
	 *
	 * @param array<string, \OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef> $variables Term key to column.
	 *
	 * @return array<string, \OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef>
	 */
	private static function named(array $variables): array {
		$named = [];
		foreach ($variables as $key => $ref) {
			if (str_starts_with((string) $key, '?') === true) {
				$named[substr((string) $key, 1)] = $ref;
			}
		}

		return $named;
	}//end named()
}//end class
