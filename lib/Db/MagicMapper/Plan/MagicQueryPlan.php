<?php

/**
 * OpenRegister MagicQueryPlan
 *
 * A checked plan tree, ready for MagicMapper::executePlan().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * A checked plan tree, ready for MagicMapper::executePlan() (REQ-SEA-003).
 *
 * Building one checks what the compiler relies on: every scan alias is used
 * once, and every join, left join or minus pairs a column of a scan on its
 * left with a column of a scan on its right.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class MagicQueryPlan {

	/**
	 * Check and keep a plan tree.
	 *
	 * @param PlanNode $root The top node.
	 *
	 * @throws InvalidPlan When an alias is used twice or a join pairs columns of the wrong sides.
	 */
	public function __construct(
		public readonly PlanNode $root,
	) {
		$this->aliasesOf(node: $root);
	}//end __construct()

	/**
	 * Every scan of the plan, left to right.
	 *
	 * @return list<Scan>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function scans(): array {
		return self::collectScans(node: $this->root);
	}//end scans()

	/**
	 * The scans under a node, left to right.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return list<Scan>
	 */
	private static function collectScans(PlanNode $node): array {
		if ($node instanceof Scan) {
			return [$node];
		}

		$scans = [];
		foreach ($node->children() as $child) {
			array_push($scans, ...self::collectScans(node: $child));
		}

		return $scans;
	}//end collectScans()

	/**
	 * The scan aliases under a node, checking the node's join pairs on the way up.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return array<string, true>
	 *
	 * @throws InvalidPlan When an alias is used twice or a join pairs columns of the wrong sides.
	 */
	private function aliasesOf(PlanNode $node): array {
		if ($node instanceof Scan) {
			return [$node->alias => true];
		}

		$sides = array_map(fn (PlanNode $child): array => $this->aliasesOf(node: $child), $node->children());
		if ($node instanceof Join || $node instanceof LeftJoin || $node instanceof Minus) {
			self::checkPairs(node: $node, sides: $sides);
		}

		return self::disjointUnion(sides: $sides);
	}//end aliasesOf()

	/**
	 * The aliases of all sides together, refusing an alias that is on two sides.
	 *
	 * @param list<array<string, true>> $sides The aliases of each child.
	 *
	 * @return array<string, true>
	 *
	 * @throws InvalidPlan When an alias is used twice.
	 */
	private static function disjointUnion(array $sides): array {
		$all = [];
		foreach ($sides as $side) {
			$twice = array_intersect_key($all, $side);
			if ($twice !== []) {
				throw new InvalidPlan('The scan alias ' . array_key_first($twice) . ' is used twice');
			}

			$all += $side;
		}

		return $all;
	}//end disjointUnion()

	/**
	 * Check that each pair of a join names a left scan first and a right scan second.
	 *
	 * @param Join|LeftJoin|Minus       $node  The join.
	 * @param list<array<string, true>> $sides The aliases on the left and on the right.
	 *
	 * @return void
	 *
	 * @throws InvalidPlan When a pair names a scan that is not on its side.
	 */
	private static function checkPairs(Join|LeftJoin|Minus $node, array $sides): void {
		foreach ($node->pairs as [$leftColumn, $rightColumn]) {
			if (isset($sides[0][$leftColumn->alias]) === false || isset($sides[1][$rightColumn->alias]) === false) {
				$pair = $leftColumn->name() . ' = ' . $rightColumn->name();
				throw new InvalidPlan('The join pair ' . $pair . ' names a scan that is not on its side');
			}
		}
	}//end checkPairs()
}//end class
