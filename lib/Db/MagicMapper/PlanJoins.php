<?php

/**
 * PlanJoins: compiles a plan's Join, LeftJoin and Minus over their compiled sides.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\PairedPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;

/**
 * Joins compile each side to its own derived table, with its own scan rules, joined on their
 * column pairs; a Minus is NOT EXISTS against the right side, which keeps its rules, so a right
 * row the caller cannot see removes nothing. Bindings follow the order of the SQL.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanJoins {

	/**
	 * Build the compiler.
	 *
	 * @param Closure(PlanNode): ?CompiledScan $source  Compiles one side to a derived table.
	 * @param Closure(ColumnRef): string       $column  Quotes a column reference, refusing one that is not plain.
	 * @param ScanTable                        $dialect Quotes identifiers for the platform.
	 */
	public function __construct(
		private readonly Closure $source,
		private readonly Closure $column,
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * A join or minus as SQL over its compiled sides.
	 *
	 * @param PairedPlan $node The node.
	 *
	 * @return CompiledScan|null The compiled node, or null when a side cannot be compiled.
	 *
	 * @throws InvalidPlan When a Minus has more than one scan on its left.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function compile(PairedPlan $node): ?CompiledScan {
		if ($node instanceof Minus) {
			return $this->minus(minus: $node);
		}

		return $this->joined(join: $node);
	}//end compile()

	/**
	 * Two sources joined on their pairs of equal columns; each side keeps its own scan rules.
	 *
	 * @param PairedPlan $join The join or left join.
	 *
	 * @return CompiledScan|null The joined sources, or null when a side cannot be compiled.
	 *
	 * @throws InvalidPlan When a side or a column is not composable.
	 */
	private function joined(PairedPlan $join): ?CompiledScan {
		$left  = ($this->source)($join->left);
		$right = ($this->source)($join->right);
		if ($left === null || $right === null) {
			return null;
		}

		return new CompiledScan(
			sql: $left->sql.self::joinKeyword(join: $join).$right->sql.' ON '.$this->joinCondition(pairs: $join->pairs),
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
		$left  = ($this->source)(self::leftScan(minus: $minus));
		$right = ($this->source)($minus->right);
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
		$sql  .= ' WHERE '.$this->joinCondition(pairs: $minus->pairs).')) AS '.$alias;

		return new CompiledScan(sql: $sql, bindings: array_merge($left->bindings, $right->bindings));
	}//end withoutMatches()

	/**
	 * The keyword of a join, with its spaces.
	 *
	 * @param PairedPlan $join The join or left join.
	 *
	 * @return string JOIN or LEFT JOIN.
	 */
	private static function joinKeyword(PairedPlan $join): string {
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
	private function joinCondition(array $pairs): string {
		if ($pairs === []) {
			return '1 = 1';
		}

		return implode(' AND ', array_map(fn (array $pair): string => ($this->column)($pair[0]).' = '.($this->column)($pair[1]), $pairs));
	}//end joinCondition()
}//end class
