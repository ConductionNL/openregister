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
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;

/**
 * Composes a query plan into one statement over the derived tables its scans compile to.
 *
 * Every scan is compiled by the given compiler, which carries the scan rules (lifecycle,
 * lenses, organisation boundary, row rule) into the derived table. The composer only adds
 * what the nodes above the scans ask for, so no node can reach a row a scan's rules refuse.
 * A scan whose rules cannot be expressed in SQL makes the whole plan uncomposable (null),
 * and the caller falls back to the PHP path.
 *
 * This first step composes a scan with the Sort and Slice above it. Any other node is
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
	 * Constructor.
	 *
	 * @param Closure(Scan): ?CompiledScan $compileScan Compiles one scan to its derived table, or null.
	 * @param ScanTable                    $dialect     Quotes identifiers for the database platform.
	 */
	public function __construct(
		private readonly Closure $compileScan,
		private readonly ScanTable $dialect,
	) {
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
		$slice = self::peel(node: $plan, class: Slice::class);
		$sort  = self::peel(node: ($slice?->input ?? $plan), class: Sort::class);

		$source = $this->source(node: ($sort?->input ?? $slice?->input ?? $plan));
		if ($source === null) {
			return null;
		}

		$sql = 'SELECT * FROM '.$source->sql.$this->orderBy(sort: $sort).self::limit(slice: $slice);

		return new CompiledScan(sql: $sql, bindings: $source->bindings);
	}//end compose()

	/**
	 * The node when it is of the given class, else null.
	 *
	 * @param PlanNode        $node  The node.
	 * @param class-string<T> $class The node class to peel off.
	 *
	 * @return T|null The node, or null.
	 *
	 * @template T of PlanNode
	 */
	private static function peel(PlanNode $node, string $class): ?PlanNode {
		if ($node instanceof $class) {
			return $node;
		}

		return null;
	}//end peel()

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
		if ($node instanceof Scan === false) {
			throw new InvalidPlan(message: 'The plan composer does not compose a '.(new \ReflectionClass($node))->getShortName().' node yet');
		}

		return ($this->compileScan)($node);
	}//end source()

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
		if ($slice === null || ($slice->limit === null && $slice->offset === 0)) {
			return '';
		}

		// SQLite and MySQL need a LIMIT before an OFFSET; the largest signed 64-bit integer means none.
		$sql = ' LIMIT '.($slice->limit ?? PHP_INT_MAX);
		if ($slice->offset > 0) {
			$sql .= ' OFFSET '.$slice->offset;
		}

		return $sql;
	}//end limit()
}//end class
