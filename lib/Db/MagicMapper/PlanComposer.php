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
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\Extend;
use OCA\OpenRegister\Db\MagicMapper\Plan\Filter;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;
use ReflectionClass;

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
	 * A column name that can be written into SQL without escaping.
	 */
	private const COLUMN = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Compiles a Filter's condition to a WHERE clause over the derived table.
	 *
	 * @var PlanFilterCompiler
	 */
	private readonly PlanFilterCompiler $filters;

	/**
	 * Compiles inline rows.
	 *
	 * @var PlanInlineRows
	 */
	private readonly PlanInlineRows $inlineRows;

	/**
	 * Compiles unions, composing each side with this composer.
	 *
	 * @var PlanUnion
	 */
	private readonly PlanUnion $unions;

	/**
	 * Compiles joins and minus, compiling each side with this composer.
	 *
	 * @var PlanJoins
	 */
	private readonly PlanJoins $joins;

	/**
	 * Compiles extends, composing each input with this composer.
	 *
	 * @var PlanExtend
	 */
	private readonly PlanExtend $extends;

	/**
	 * Constructor.
	 *
	 * @param Closure(Scan): ?CompiledScan $compileScan Compiles one scan to its derived table, or null.
	 * @param ScanTable                    $dialect     Quotes identifiers for the database platform.
	 */
	public function __construct(
		private readonly Closure $compileScan,
		private readonly ScanTable $dialect,
	) {
		$this->filters    = new PlanFilterCompiler(dialect: $dialect);
		$this->inlineRows = new PlanInlineRows(dialect: $dialect);
		$this->unions     = new PlanUnion(
			compose: fn (PlanNode $plan): ?CompiledScan => $this->compose(plan: $plan),
			dialect: $dialect
		);
		$this->joins      = new PlanJoins(
			source: fn (PlanNode $node): ?CompiledScan => $this->source(node: $node),
			column: fn (ColumnRef $ref): string => $this->column(ref: $ref),
			dialect: $dialect
		);
		$this->extends    = new PlanExtend(
			compose: fn (PlanNode $plan): ?CompiledScan => $this->compose(plan: $plan),
			dialect: $dialect,
			unions: $this->unions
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
		$layers = self::layers(plan: $plan);
		self::assertSortable(layers: $layers);
		$source = $this->source(node: $layers['scan']);
		if ($source === null) {
			return null;
		}

		$where  = $this->filters->where(filter: $layers[Filter::class]);
		$select = 'SELECT '.self::distinct(distinct: $layers[Distinct::class]).$this->columns(project: $layers[Project::class]).' FROM ';
		$sql    = $select.$source->sql.$where->sql.$this->orderBy(sort: $layers[Sort::class]).self::limit(slice: $layers[Slice::class]);

		return new CompiledScan(sql: $sql, bindings: array_merge($source->bindings, $where->bindings));
	}//end compose()

	/**
	 * The wrapping nodes of a plan, peeled from the top in the order Slice, Distinct, Project,
	 * Sort, Filter, each null when the plan has none, and the node under them as `scan`.
	 *
	 * @param PlanNode $plan The plan.
	 *
	 * @return array<string, PlanNode|null> The layers by node class, and `scan`.
	 */
	private static function layers(PlanNode $plan): array {
		$layers = [];
		foreach ([Slice::class, Distinct::class, Project::class, Sort::class, Filter::class] as $class) {
			$layers[$class] = null;
			if ($plan instanceof $class) {
				$layers[$class] = $plan;
				$plan           = $plan->input;
			}
		}

		$layers['scan'] = $plan;
		return $layers;
	}//end layers()

	/**
	 * Refuse a DISTINCT projection sorted by a column it does not select.
	 *
	 * Distinct rows have no single value of a column left out of the projection, so
	 * PostgreSQL refuses that ORDER BY and the other platforms pick one arbitrarily.
	 *
	 * @param array<string, PlanNode|null> $layers The plan's layers.
	 *
	 * @return void
	 *
	 * @throws InvalidPlan When a sort column is not projected under Distinct.
	 */
	private static function assertSortable(array $layers): void {
		$project = self::sortedDistinctProjection(layers: $layers);
		$sort    = $layers[Sort::class];
		if ($project === null || $sort instanceof Sort === false) {
			return;
		}

		$selected = array_map(static fn (ColumnRef $column): string => $column->name(), $project->columns);
		foreach ($sort->keys as [$column]) {
			if (in_array($column->name(), $selected, true) === false) {
				throw new InvalidPlan(message: 'A distinct projection cannot be sorted by a column it does not select: '.$column->name());
			}
		}
	}//end assertSortable()

	/**
	 * The projection of a plan that is both distinct and sorted and selects columns, else null.
	 *
	 * @param array<string, PlanNode|null> $layers The plan's layers.
	 *
	 * @return Project|null The projection.
	 */
	private static function sortedDistinctProjection(array $layers): ?Project {
		$project = $layers[Project::class];
		if ($project instanceof Project === false || $layers[Distinct::class] === null || $layers[Sort::class] === null || $project->columns === []) {
			return null;
		}

		return $project;
	}//end sortedDistinctProjection()

	/**
	 * The DISTINCT keyword when the plan asks for distinct rows.
	 *
	 * @param Distinct|null $distinct The node, or null.
	 *
	 * @return string The keyword with its trailing space, or an empty string.
	 */
	private static function distinct(?Distinct $distinct): string {
		if ($distinct === null) {
			return '';
		}

		return 'DISTINCT ';
	}//end distinct()

	/**
	 * The select list: the projected columns, or every column without a projection.
	 *
	 * @param Project|null $project The projection, or null.
	 *
	 * @return string The select list.
	 *
	 * @throws InvalidPlan When a projected column is not a plain identifier.
	 */
	private function columns(?Project $project): string {
		if ($project === null || $project->columns === []) {
			return '*';
		}

		return implode(', ', array_map(fn (ColumnRef $column): string => $this->column(ref: $column), $project->columns));
	}//end columns()

	/**
	 * The compiled scan under the Sort and Slice.
	 *
	 * @param PlanNode $node The node under the Sort and Slice.
	 *
	 * @return CompiledScan|null The derived table, or null when its rules cannot be expressed in SQL.
	 *
	 * @throws InvalidPlan When the node is not a scan.
	 */
	private function source(PlanNode $node): ?CompiledScan {
		if ($node instanceof Scan) {
			return ($this->compileScan)($node);
		}

		if ($node instanceof Join || $node instanceof LeftJoin || $node instanceof Minus) {
			return $this->joins->compile(node: $node);
		}

		return $this->setSource(node: $node);
	}//end source()

	/**
	 * The derived table of a Union, an Extend or inline rows.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return CompiledScan|null The derived table, or null when a scan under it cannot be compiled.
	 *
	 * @throws InvalidPlan When the node is not composed yet.
	 */
	private function setSource(PlanNode $node): ?CompiledScan {
		if ($node instanceof Values) {
			return $this->inlineRows->compile(values: $node);
		}

		if ($node instanceof Union) {
			return $this->unions->compile(union: $node);
		}

		if ($node instanceof Extend) {
			return $this->extends->compile(extend: $node);
		}

		throw new InvalidPlan(message: 'The plan composer does not compose a '.(new ReflectionClass($node))->getShortName().' node yet');
	}//end setSource()

	/**
	 * The ORDER BY clause of a Sort, or an empty string without one.
	 *
	 * @param Sort|null $sort The sort.
	 *
	 * @return string The clause with its leading space.
	 *
	 * @throws InvalidPlan When a sort column is not a plain identifier.
	 */
	private function orderBy(?Sort $sort): string {
		if ($sort === null || $sort->keys === []) {
			return '';
		}

		$keys = [];
		foreach ($sort->keys as [$column, $descending]) {
			$keys[] = $this->column(ref: $column).self::direction(descending: $descending);
		}

		return ' ORDER BY '.implode(', ', $keys);
	}//end orderBy()

	/**
	 * A column reference, quoted for the platform.
	 *
	 * @param ColumnRef $ref The column.
	 *
	 * @return string The quoted `alias.column`.
	 *
	 * @throws InvalidPlan When the alias or the column is not a plain identifier.
	 */
	private function column(ColumnRef $ref): string {
		if (preg_match(self::COLUMN, $ref->alias) !== 1 || preg_match(self::COLUMN, $ref->column) !== 1) {
			throw new InvalidPlan(message: 'A column reference must name plain identifiers: '.$ref->name());
		}

		return $this->dialect->quoted(column: $ref->alias).'.'.$this->dialect->quoted(column: $ref->column);
	}//end column()

	/**
	 * The sort direction keyword.
	 *
	 * @param bool $descending True for descending.
	 *
	 * @return string The keyword with its leading space.
	 */
	private static function direction(bool $descending): string {
		if ($descending === true) {
			return ' DESC';
		}

		return ' ASC';
	}//end direction()

	/**
	 * The LIMIT and OFFSET of a Slice, as integer literals, or an empty string without one.
	 *
	 * @param Slice|null $slice The slice.
	 *
	 * @return string The clause with its leading space.
	 */
	private static function limit(?Slice $slice): string {
		if (self::slicesNothing(slice: $slice) === true) {
			return '';
		}

		// SQLite and MySQL need a LIMIT before an OFFSET; the largest signed 64-bit integer means none.
		$sql = ' LIMIT '.($slice->limit ?? PHP_INT_MAX);
		if ($slice->offset > 0) {
			$sql .= ' OFFSET '.$slice->offset;
		}

		return $sql;
	}//end limit()

	/**
	 * Whether a slice is absent or neither limits nor skips any row.
	 *
	 * @param Slice|null $slice The slice.
	 *
	 * @return bool True when there is nothing to add.
	 *
	 * @psalm-assert-if-false Slice $slice
	 */
	private static function slicesNothing(?Slice $slice): bool {
		return $slice === null || ($slice->limit === null && $slice->offset === 0);
	}//end slicesNothing()
}//end class
