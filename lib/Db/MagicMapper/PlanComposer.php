<?php

/**
 * PlanComposer: composes the nodes of a query plan above its scans into one SQL statement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;

/**
 * Composes a query plan into one statement over the derived tables its scans compile to.
 *
 * Every scan is compiled by the given compiler, which carries the scan rules (lifecycle,
 * lenses, organisation boundary, row rule) into the derived table. The composer only adds
 * what the nodes above the scans ask for, so no node can reach a row a scan's rules refuse.
 * A scan whose rules cannot be expressed in SQL makes the whole plan uncomposable (null),
 * and the caller falls back to the PHP path.
 *
 * This first step composes scans joined by Join and LeftJoin or narrowed by Minus, with the Filter, Sort, Project,
 * Distinct and Slice above them, in that order from the scans up. Any other node is
 * refused with InvalidPlan until it is composed here.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanComposer {

	/**
	 * Compiles a Filter's condition to a WHERE clause over the derived table.
	 *
	 * @var PlanFilterCompiler
	 */
	private readonly PlanFilterCompiler $filters;

	/**
	 * Renders the select list, ORDER BY and LIMIT.
	 *
	 * @var PlanClauses
	 */
	private readonly PlanClauses $clauses;

	/**
	 * Renders a Group layer's select list and GROUP BY.
	 *
	 * @var PlanGroupClauses
	 */
	private readonly PlanGroupClauses $groups;

	/**
	 * Compiles the node under the wrapping nodes.
	 *
	 * @var PlanSources
	 */
	private PlanSources $sources;

	/**
	 * Constructor.
	 *
	 * @param Closure(Scan): ?CompiledScan $compileScan Compiles one scan to its derived table, or null.
	 * @param ScanTable                    $dialect     Quotes identifiers for the database platform.
	 */
	public function __construct(Closure $compileScan, ScanTable $dialect) {
		$this->filters = new PlanFilterCompiler(dialect: $dialect);
		$this->clauses = new PlanClauses(dialect: $dialect);
		$this->groups  = new PlanGroupClauses(clauses: $this->clauses, dialect: $dialect);
		$this->sources = new PlanSources(
			compileScan: $compileScan,
			compose: fn (PlanNode $plan): ?CompiledScan => $this->compose(plan: $plan),
			column: fn (ColumnRef $ref): string => $this->clauses->column(ref: $ref),
			dialect: $dialect
		);
	}//end __construct()

	/**
	 * The plan as one statement with its positional bindings, or null when a scan cannot be compiled.
	 *
	 * @param PlanNode $plan The plan.
	 *
	 * @return CompiledScan|null The statement and its bindings.
	 *
	 * @throws InvalidPlan When the plan holds a node this composer does not compose yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function compose(PlanNode $plan): ?CompiledScan {
		$layers = new PlanLayers(plan: $plan);
		$this->clauses->assertSortable(layers: $layers);
		$source = $this->sources->source(node: $layers->source);
		if ($source === null) {
			return null;
		}

		$where  = $this->filters->where(filter: $layers->filter);
		$select = 'SELECT '.self::distinct(distinct: $layers->distinct).$this->groups->selectList(layers: $layers).' FROM ';
		$sql    = $select.$source->sql.$where->sql.$this->groups->groupBy(layers: $layers);
		$sql   .= $this->clauses->orderBy(sort: $layers->sort).$this->clauses->limit(slice: $layers->slice);

		return new CompiledScan(sql: $sql, bindings: array_merge($source->bindings, $where->bindings));
	}//end compose()

	/**
	 * The DISTINCT keyword when the plan asks for distinct rows.
	 *
	 * @param bool $distinct Whether the plan asks for distinct rows.
	 *
	 * @return string The keyword with its trailing space, or an empty string.
	 */
	private static function distinct(bool $distinct): string {
		if ($distinct === false) {
			return '';
		}

		return 'DISTINCT ';
	}//end distinct()
}//end class
