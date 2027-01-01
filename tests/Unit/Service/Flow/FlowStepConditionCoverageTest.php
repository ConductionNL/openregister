<?php

/**
 * FlowStepCondition: a step's condition splits its items, and the unmatched ones skip or drop.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowStepCondition;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowStepCondition::class)]
class FlowStepConditionCoverageTest extends TestCase {

	/**
	 * Three items, the first and last open.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function items(): array {
		return [
			['json' => ['status' => 'open']],
			['json' => ['status' => 'closed']],
			['json' => ['status' => 'open']],
		];
	}//end items()

	/**
	 * A condition on the item's json.
	 *
	 * @param string $mode The condition mode.
	 *
	 * @return FlowStepCondition
	 */
	private function openOnly(string $mode=FlowStepCondition::MODE_SKIP): FlowStepCondition {
		return new FlowStepCondition(['==' => [['var' => 'json.status'], 'open']], $mode);
	}//end openOnly()

	/**
	 * The split keeps the items the condition accepts, and the node runs when some matched.
	 *
	 * @return void
	 */
	public function testSplitKeepsTheMatchingItems(): void {
		$condition = $this->openOnly();

		$matched = $condition->split($this->items(), []);

		$this->assertSame([['json' => ['status' => 'open']], ['json' => ['status' => 'open']]], $matched);
		$this->assertTrue($condition->runsNode());
	}//end testSplitKeepsTheMatchingItems()

	/**
	 * The expression sees the item index, the item count and the context.
	 *
	 * @return void
	 */
	public function testTheExpressionSeesIndexCountAndContext(): void {
		$condition = new FlowStepCondition(['and' => [['==' => [['var' => 'itemIndex'], 1]], ['==' => [['var' => 'itemCount'], 3]], ['==' => [['var' => 'context.tenant'], 'a']]]], FlowStepCondition::MODE_SKIP);

		$matched = $condition->split($this->items(), ['tenant' => 'a']);

		$this->assertSame([['json' => ['status' => 'closed']]], $matched);
	}//end testTheExpressionSeesIndexCountAndContext()

	/**
	 * The node does not run when items arrived and none matched, and does run when none arrived.
	 *
	 * @return void
	 */
	public function testTheNodeSkipsWhenNothingMatchedButRunsWithNoInput(): void {
		$none = new FlowStepCondition(['==' => [1, 2]], FlowStepCondition::MODE_SKIP);
		$none->split($this->items(), []);
		$this->assertFalse($none->runsNode());

		$empty = $this->openOnly();
		$empty->split([], []);
		$this->assertTrue($empty->runsNode());
	}//end testTheNodeSkipsWhenNothingMatchedButRunsWithNoInput()

	/**
	 * In skip mode the unmatched items pass through after the node's output, paired to their own index.
	 *
	 * @return void
	 */
	public function testSkipModePassesTheUnmatchedItemsThrough(): void {
		$condition = $this->openOnly();
		$condition->split($this->items(), []);

		$merged = $condition->merge([['json' => ['x' => 1], 'pairedItem' => ['item' => 1]]]);

		$this->assertCount(2, $merged);
		$this->assertSame(['x' => 1], $merged[0]['json']);
		$this->assertSame(['item' => 2], $merged[0]['pairedItem']);
		$this->assertSame(['status' => 'closed'], $merged[1]['json']);
		$this->assertSame(['item' => 1], $merged[1]['pairedItem']);
	}//end testSkipModePassesTheUnmatchedItemsThrough()

	/**
	 * In drop mode the unmatched items are gone from the output.
	 *
	 * @return void
	 */
	public function testDropModeLeavesTheUnmatchedItemsOut(): void {
		$condition = $this->openOnly(FlowStepCondition::MODE_DROP);
		$condition->split($this->items(), []);

		$merged = $condition->merge([['json' => ['x' => 1], 'pairedItem' => ['item' => 0]]]);

		$this->assertCount(1, $merged);
		$this->assertSame(['item' => 0], $merged[0]['pairedItem']);
	}//end testDropModeLeavesTheUnmatchedItemsOut()

	/**
	 * The report accounts for the split under the mode's own label.
	 *
	 * @return void
	 */
	public function testTheReportAccountsForTheSplit(): void {
		$skip   = $this->openOnly();
		$report = new FlowStepReport();
		$skip->split($this->items(), []);
		$skip->report([FlowStepReport::CONTEXT_KEY => $report], 3);

		$this->assertSame(['mode' => 'skip', 'in' => 3, 'matched' => 2, 'out' => 3, 'unactioned' => 1], $report->value('condition'));

		$drop       = $this->openOnly(FlowStepCondition::MODE_DROP);
		$dropReport = new FlowStepReport();
		$drop->split($this->items(), []);
		$drop->report([FlowStepReport::CONTEXT_KEY => $dropReport], 2);

		$this->assertSame(['mode' => 'drop', 'in' => 3, 'matched' => 2, 'out' => 2, 'dropped' => 1], $dropReport->value('condition'));
	}//end testTheReportAccountsForTheSplit()

	/**
	 * Without a report in the context nothing is recorded and nothing fails.
	 *
	 * @return void
	 */
	public function testAMissingReportIsIgnored(): void {
		$condition = $this->openOnly();
		$condition->split($this->items(), []);

		$condition->report([], 2);

		// Reaching this line without an error is the assertion: no report, no record.
		$this->addToAssertionCount(1);
	}//end testAMissingReportIsIgnored()
}//end class
