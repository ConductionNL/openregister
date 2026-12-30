<?php

/**
 * Unit tests for FlowStepCondition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowStepCondition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStepCondition::class)]
final class FlowStepConditionTest extends TestCase {

	/**
	 * Items whose expression holds are the ones the node runs on, renumbered from 0.
	 *
	 * @return void
	 */
	public function testSplitKeepsTheMatchingItems(): void {
		$condition = new FlowStepCondition(logic: ['>' => [['var' => 'json.n'], 1]], mode: FlowStepCondition::MODE_DROP);

		$out = $condition->split(
			items: [FlowItems::item(json: ['n' => 1]), FlowItems::item(json: ['n' => 2]), FlowItems::item(json: ['n' => 3])],
			context: []
		);

		self::assertSame([2, 3], array_map(static fn (array $item): int => $item['json']['n'], $out));
		self::assertTrue($condition->runsNode());
	}//end testSplitKeepsTheMatchingItems()

	/**
	 * The expression sees each item's own input index, the item count and the run context.
	 *
	 * @return void
	 */
	public function testTheExpressionSeesIndexCountAndContext(): void {
		$logic = ['and' => [
			['==' => [['var' => 'itemIndex'], 1]],
			['==' => [['var' => 'itemCount'], 3]],
			['==' => [['var' => 'context.mode'], 'live']],
		]];
		$condition = new FlowStepCondition(logic: $logic, mode: FlowStepCondition::MODE_SKIP);

		$out = $condition->split(
			items: [FlowItems::item(json: ['n' => 'a']), FlowItems::item(json: ['n' => 'b']), FlowItems::item(json: ['n' => 'c'])],
			context: ['mode' => 'live']
		);

		self::assertCount(1, $out);
		self::assertSame('b', $out[0]['json']['n']);
	}//end testTheExpressionSeesIndexCountAndContext()

	/**
	 * In skip mode an unmatched item passes through paired to its own input index.
	 *
	 * @return void
	 */
	public function testSkipModePassesUnmatchedItemsThroughUnderTheirOwnIndex(): void {
		$condition = new FlowStepCondition(logic: ['==' => [['var' => 'itemIndex'], 0]], mode: FlowStepCondition::MODE_SKIP);
		$condition->split(items: [FlowItems::item(json: ['n' => 'a']), FlowItems::item(json: ['n' => 'b'])], context: []);

		$merged = $condition->merge(nodeOut: []);

		self::assertCount(1, $merged);
		self::assertSame('b', $merged[0]['json']['n']);
		self::assertSame(['item' => 1], $merged[0]['pairedItem']);
	}//end testSkipModePassesUnmatchedItemsThroughUnderTheirOwnIndex()

	/**
	 * A step whose every item was gated out does not run its node.
	 *
	 * @return void
	 */
	public function testNoMatchMeansTheNodeDoesNotRun(): void {
		$condition = new FlowStepCondition(logic: false, mode: FlowStepCondition::MODE_DROP);

		self::assertSame([], $condition->split(items: [FlowItems::item(json: ['n' => 1])], context: []));
		self::assertFalse($condition->runsNode());
	}//end testNoMatchMeansTheNodeDoesNotRun()
}//end class
