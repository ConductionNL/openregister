<?php

/**
 * Tests for PairedPlan: the two sides and the column pairs every binary plan node carries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\PairedPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;
use PHPUnit\Framework\TestCase;

/**
 * Exercised through Minus, the binary node that adds nothing of its own.
 *
 * @covers \OCA\OpenRegister\Db\MagicMapper\Plan\PairedPlan
 * @uses \OCA\OpenRegister\Db\MagicMapper\Plan\JoinSides
 * @uses \OCA\OpenRegister\Db\MagicMapper\Plan\Values
 */
final class PairedPlanTest extends TestCase {

	/**
	 * The node takes its left and right side from the sides it is given, and the sides are its children in that order.
	 *
	 * @return void
	 */
	public function testTheSidesAreTheChildrenLeftFirst(): void {
		$left  = new Values(variables: ['a'], rows: [[1]], alias: 'l');
		$right = new Values(variables: ['a'], rows: [[2]], alias: 'r');

		$node = new Minus(sides: new JoinSides(left: $left, right: $right), pairs: [['a', 'a']]);

		$this->assertInstanceOf(PairedPlan::class, $node);
		$this->assertSame($left, $node->left);
		$this->assertSame($right, $node->right);
		$this->assertSame([$left, $right], $node->children());
		$this->assertSame([['a', 'a']], $node->pairs);
	}//end testTheSidesAreTheChildrenLeftFirst()

	/**
	 * Without pairs the node pairs no columns.
	 *
	 * @return void
	 */
	public function testPairsDefaultToNone(): void {
		$side = new Values(variables: [], rows: []);

		$this->assertSame([], (new Minus(sides: new JoinSides(left: $side, right: $side)))->pairs);
	}//end testPairsDefaultToNone()
}//end class
