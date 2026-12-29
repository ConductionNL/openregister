<?php

/**
 * A two-sided plan node keeps its sides apart and in order.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan;

use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\PairedPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\Plan\PairedPlan
 * @covers \OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides
 */
final class PairedPlanTest extends TestCase {

	/**
	 * A leaf plan node with no children.
	 *
	 * @return PlanNode
	 */
	private function leaf(): PlanNode {
		return new class implements PlanNode {

			/**
			 * No children.
			 *
			 * @return array
			 */
			public function children(): array {
				return [];
			}//end children()
		};
	}//end leaf()

	/**
	 * Every node kind built on the paired plan.
	 *
	 * @return array<string, array{class-string<PairedPlan>}>
	 */
	public static function kinds(): array {
		return [
			'join' => [Join::class],
			'left join' => [LeftJoin::class],
			'minus' => [Minus::class],
		];
	}//end kinds()

	/**
	 * The sides are read from the join sides, and the children are left then right.
	 *
	 * @param class-string<PairedPlan> $kind The node kind.
	 *
	 * @return void
	 */
	#[DataProvider('kinds')]
	public function testChildrenAreTheLeftThenTheRightSide(string $kind): void {
		$left = $this->leaf();
		$right = $this->leaf();

		$node = new $kind(sides: new JoinSides(left: $left, right: $right), pairs: [['l' => 'ownerId', 'r' => '_uuid']]);

		$this->assertSame(expected: $left, actual: $node->left);
		$this->assertSame(expected: $right, actual: $node->right);
		$this->assertSame(expected: [$left, $right], actual: $node->children());
		$this->assertSame(expected: [['l' => 'ownerId', 'r' => '_uuid']], actual: $node->pairs);
	}//end testChildrenAreTheLeftThenTheRightSide()

	/**
	 * A node built without join pairs has none.
	 *
	 * @param class-string<PairedPlan> $kind The node kind.
	 *
	 * @return void
	 */
	#[DataProvider('kinds')]
	public function testPairsDefaultToNone(string $kind): void {
		$node = new $kind(sides: new JoinSides(left: $this->leaf(), right: $this->leaf()));

		$this->assertSame(expected: [], actual: $node->pairs);
		$this->assertCount(expectedCount: 2, haystack: $node->children());
	}//end testPairsDefaultToNone()
}//end class
