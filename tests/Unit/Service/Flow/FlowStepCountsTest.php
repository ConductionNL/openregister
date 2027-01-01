<?php

/**
 * Tests for the named counts a flow step adds to its report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowStepCounts;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Counts are summed by name, added to a step's report, and declared per item as JSONLogic.
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
 */
#[CoversClass(FlowStepCounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
final class FlowStepCountsTest extends TestCase {

	/**
	 * Two sets of counts add up by name; a non-string name or a non-integer count is left out.
	 *
	 * @return void
	 */
	public function testSumAddsByNameAndLeavesOutWhatIsNotAWholeNumber(): void {
		$sum = (new FlowStepCounts())->sum(
			['created' => 2, 'skipped' => 1, 'ratio' => 0.5, 0 => 9],
			['created' => 3, 'failed' => 1, 'skipped' => '4']
		);

		self::assertSame(['created' => 5, 'skipped' => 1, 'failed' => 1], $sum);
	}//end testSumAddsByNameAndLeavesOutWhatIsNotAWholeNumber()

	/**
	 * Counts added twice accumulate in the step's report under the counts key.
	 *
	 * @return void
	 */
	public function testAddAccumulatesInTheStepsReport(): void {
		$report  = new FlowStepReport();
		$context = [FlowStepReport::CONTEXT_KEY => $report];
		$counts  = new FlowStepCounts();

		$counts->add($context, ['created' => 2]);
		$counts->add($context, ['created' => 1, 'failed' => 1]);

		self::assertSame(['created' => 3, 'failed' => 1], $report->value(FlowStepCounts::REPORT_KEY));
	}//end testAddAccumulatesInTheStepsReport()

	/**
	 * Without a report, or with no counts, nothing is written.
	 *
	 * @return void
	 */
	public function testAddWithoutAReportOrCountsWritesNothing(): void {
		$report = new FlowStepReport();
		$counts = new FlowStepCounts();

		$counts->add([], ['created' => 1]);
		$counts->add([FlowStepReport::CONTEXT_KEY => 'not a report'], ['created' => 1]);
		$counts->add([FlowStepReport::CONTEXT_KEY => $report], []);

		self::assertNull($report->value(FlowStepCounts::REPORT_KEY));
	}//end testAddWithoutAReportOrCountsWritesNothing()

	/**
	 * Each declared count is its expression summed over the items, which see their own json and position.
	 *
	 * @return void
	 */
	public function testOfItemsSumsEachExpressionOverTheItems(): void {
		$items = [
			['json' => ['status' => 'open']],
			['json' => ['status' => 'closed']],
			['json' => ['status' => 'open']],
		];

		$counts = (new FlowStepCounts())->ofItems(
			[
				'open' => ['if' => [['==' => [['var' => 'json.status'], 'open']], 1, 0]],
				'positions' => ['var' => 'itemIndex'],
				'items' => ['var' => 'itemCount'],
			],
			['items' => $items, 'context' => []]
		);

		self::assertSame(['open' => 2, 'positions' => 3, 'items' => 9], $counts);
	}//end testOfItemsSumsEachExpressionOverTheItems()

	/**
	 * No items count zero for every declared name.
	 *
	 * @return void
	 */
	public function testNoItemsCountZero(): void {
		self::assertSame(['open' => 0], (new FlowStepCounts())->ofItems(['open' => 1], ['items' => [], 'context' => []]));
	}//end testNoItemsCountZero()
}//end class
