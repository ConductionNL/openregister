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

		if (self::isJoin(node: $node) === true) {
			return $this->joined(join: $node);
		}

		if ($node instanceof Minus) {
			return $this->minus(minus: $node);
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

		throw new InvalidPlan(message: 'The plan composer does not compose a '.(new \ReflectionClass($node))->getShortName().' node yet');
	}//end setSource()

	/**
	 * Whether a node is an inner or a left join.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return bool True for Join and LeftJoin.
	 *
	 * @psalm-assert-if-true Join|LeftJoin $node
	 */
	private static function isJoin(PlanNode $node): bool {
		return $node instanceof Join || $node instanceof LeftJoin;
	}//end isJoin()

	/**
	 * Two sources joined on their pairs of equal columns; each side keeps its own scan rules.
	 *
	 * @param Join|LeftJoin $join The join.
	 *
	 * @return CompiledScan|null The joined sources, or null when a side cannot be compiled.
	 *
	 * @throws InvalidPlan When a side or a column is not composable.
	 */
	private function joined(Join|LeftJoin $join): ?CompiledScan {
		$left  = $this->source(node: $join->left);
		$right = $this->source(node: $join->right);
		if ($left === null || $right === null) {
			return null;
		}

		return new CompiledScan(
			sql: $left->sql.self::joinKeyword(join: $join).$right->sql.' ON '.$this->on(pairs: $join->pairs),
			bindings: array_merge($left->bindings, $right->bindings)
		);
	}//end joined()

	/**
	 * The left scan without the rows that have a match on the right, under the left scan's alias.
	 *
	 * Without pairs no row shares a column with the right side, so nothing is removed.
	 *
	 * @param Minus $minus The minus.
	 *
	 * @return CompiledScan|null The remaining rows as a derived table, or null when a side cannot be compiled.
	 *
	 * @throws InvalidPlan When the left side is not a single scan, or a column is not composable.
	 */
	private function minus(Minus $minus): ?CompiledScan {
		$left  = $this->source(node: self::leftScan(minus: $minus));
		$right = $this->source(node: $minus->right);
		if ($left === null || $right === null || $minus->pairs === []) {
			return self::unlessUncompiled(left: $left, right: $right);
		}

		return $this->withoutMatches(minus: $minus, sides: [$left, $right, self::leftScan(minus: $minus)->alias]);
	}//end minus()

	/**
	 * The left side of a Minus, which must be a single scan for now.
	 *
	 * @param Minus $minus The minus.
	 *
	 * @return Scan The left scan.
	 *
	 * @throws InvalidPlan When the left side is not a single scan.
	 */
	private static function leftScan(Minus $minus): Scan {
		if ($minus->left instanceof Scan === false) {
			throw new InvalidPlan(message: 'The plan composer composes a Minus over a single scan only, for now');
		}

		return $minus->left;
	}//end leftScan()

	/**
	 * The left side as it is, or null when either side could not be compiled.
	 *
	 * @param CompiledScan|null $left  The compiled left side.
	 * @param CompiledScan|null $right The compiled right side.
	 *
	 * @return CompiledScan|null The left side, or null.
	 */
	private static function unlessUncompiled(?CompiledScan $left, ?CompiledScan $right): ?CompiledScan {
		if ($right === null) {
			return null;
		}

		return $left;
	}//end unlessUncompiled()

	/**
	 * The left rows that have no match on the right, as a derived table under the left scan's alias.
	 *
	 * @param Minus                                    $minus The minus, with its pairs.
	 * @param array{CompiledScan, CompiledScan, string} $sides The compiled left and right sides, and the left alias.
	 *
	 * @return CompiledScan The remaining rows.
	 *
	 * @throws InvalidPlan When a column is not composable.
	 */
	private function withoutMatches(Minus $minus, array $sides): CompiledScan {
		[$left, $right, $leftAlias] = $sides;
		$alias = $this->dialect->quoted(column: $leftAlias);
		$sql   = '(SELECT '.$alias.'.* FROM '.$left->sql.' WHERE NOT EXISTS (SELECT 1 FROM '.$right->sql;
		$sql  .= ' WHERE '.$this->on(pairs: $minus->pairs).')) AS '.$alias;

		return new CompiledScan(sql: $sql, bindings: array_merge($left->bindings, $right->bindings));
	}//end withoutMatches()

	/**
	 * The keyword of a join, with its spaces.
	 *
	 * @param Join|LeftJoin $join The join.
	 *
	 * @return string JOIN or LEFT JOIN.
	 */
	private static function joinKeyword(Join|LeftJoin $join): string {
		if ($join instanceof LeftJoin) {
			return ' LEFT JOIN ';
		}

		return ' JOIN ';
	}//end joinKeyword()

	/**
	 * The join condition: every pair of columns equal, or always true without pairs.
	 *
	 * @param list<array{ColumnRef, ColumnRef}> $pairs The pairs, left side first.
	 *
	 * @return string The condition.
	 *
	 * @throws InvalidPlan When a column is not a plain identifier.
	 */
	private function on(array $pairs): string {
		if ($pairs === []) {
			return '1 = 1';
		}

		return implode(' AND ', array_map(fn (array $pair): string => $this->column(ref: $pair[0]).' = '.$this->column(ref: $pair[1]), $pairs));
	}//end on()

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
