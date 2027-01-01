<?php

/**
 * PairedPlan: what Join, LeftJoin and Minus share over a left and a right plan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan;

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\PairedPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The shared pairing of a left and a right plan.
 */
#[CoversClass(PairedPlan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Join::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Minus::class)]
class PairedPlanTest extends TestCase {

	/**
	 * A leaf plan with no children.
	 *
	 * @return PlanNode
	 */
	private function leaf(): PlanNode {
		return new class implements PlanNode {
			/**
			 * No children.
			 *
			 * @return array<int, PlanNode>
			 */
			public function children(): array {
				return [];
			}
		};
	}//end leaf()

	/**
	 * The three plans that pair two plans.
	 *
	 * @return array<string, array{0: class-string<PairedPlan>}>
	 */
	public static function pairedKinds(): array {
		return [
			'join'      => [Join::class],
			'left join' => [LeftJoin::class],
			'minus'     => [Minus::class],
		];
	}//end pairedKinds()

	/**
	 * The children are the left plan, then the right plan, whatever the subclass.
	 *
	 * @param class-string<PairedPlan> $kind The subclass under test.
	 *
	 * @return void
	 */
	#[DataProvider('pairedKinds')]
	public function testChildrenAreTheLeftThenTheRightPlan(string $kind): void {
		$left  = $this->leaf();
		$right = $this->leaf();

		$plan = new $kind(sides: new JoinSides(left: $left, right: $right));

		$this->assertInstanceOf(expected: PairedPlan::class, actual: $plan);
		$this->assertSame(expected: [$left, $right], actual: $plan->children());
		$this->assertSame(expected: $left, actual: $plan->left);
		$this->assertSame(expected: $right, actual: $plan->right);
	}//end testChildrenAreTheLeftThenTheRightPlan()

	/**
	 * Swapping the sides swaps the children: the order is not sorted or deduplicated.
	 *
	 * @return void
	 */
	public function testSwappedSidesGiveSwappedChildren(): void {
		$one = $this->leaf();
		$two = $this->leaf();

		$this->assertSame(expected: [$two, $one], actual: (new Join(sides: new JoinSides(left: $two, right: $one)))->children());
		$this->assertSame(expected: [$one, $one], actual: (new Minus(sides: new JoinSides(left: $one, right: $one)))->children());
	}//end testSwappedSidesGiveSwappedChildren()

	/**
	 * Without pairs a plan is a cross product: the pairs are empty.
	 *
	 * @return void
	 */
	public function testPairsDefaultToNone(): void {
		$plan = new Join(sides: new JoinSides(left: $this->leaf(), right: $this->leaf()));

		$this->assertSame(expected: [], actual: $plan->pairs);
	}//end testPairsDefaultToNone()

	/**
	 * The given pairs are kept in order, left column first.
	 *
	 * @return void
	 */
	public function testPairsAreKeptInTheGivenOrder(): void {
		$first  = [new ColumnRef(alias: 'pand', column: 'heeftAdres'), new ColumnRef(alias: 'adres', column: '_uuid')];
		$second = [new ColumnRef(alias: 'pand', column: '_uuid'), new ColumnRef(alias: 'vergunning', column: 'betreftPand')];

		$plan = new LeftJoin(sides: new JoinSides(left: $this->leaf(), right: $this->leaf()), pairs: [$first, $second]);

		$this->assertSame(expected: [$first, $second], actual: $plan->pairs);
		$this->assertSame(expected: 'heeftAdres', actual: $plan->pairs[0][0]->column);
	}//end testPairsAreKeptInTheGivenOrder()
}//end class
