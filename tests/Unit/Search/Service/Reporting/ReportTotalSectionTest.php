<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * A total section with a metric list answers one row with a cell per metric, and a
 * malformed list or an unreadable expression is refused before anything is read.
 *
 * @spec openspec/changes/report-total-section-metrics/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportTotalSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportTotalSection::class)]
#[UsesClass(ReportGroupedTable::class)]
#[UsesClass(ReportMetricExpression::class)]
final class ReportTotalSectionTest extends TestCase {
	/**
	 * The queries the section sent, in order.
	 *
	 * @var list<AggregationQuery>
	 */
	private array $sent = [];

	/**
	 * A section whose runner answers each query with the value of its field and records it.
	 *
	 * @param array<string, int|float> $values The value by field, 'count' for a count.
	 */
	private function section(array $values): ReportTotalSection {
		return new ReportTotalSection(function (AggregationQuery $query) use ($values): array {
			$this->sent[] = $query;

			return ['value' => ($values[$query->field ?? 'count'] ?? 0)];
		});
	}

	public function testItAppliesOnlyToATotalSectionThatListsMetrics(): void {
		$section = $this->section([]);

		$this->assertTrue($section->applies(['type' => 'total', 'metrics' => [['metric' => 'count']]]));
		$this->assertFalse($section->applies(['type' => 'total']));
		$this->assertFalse($section->applies(['type' => 'grouped', 'groupBy' => 'status', 'metrics' => [['metric' => 'count']]]));
	}

	public function testItAnswersOneRowWithACellPerMetricAndNoGroupColumn(): void {
		$section = $this->section(['points' => 5500, 'count' => 6]);

		$data = $section->data(
			[
				'type'    => 'total',
				'metrics' => [
					['metric' => 'sum', 'field' => 'points', 'as' => 'v', 'label' => 'Outstanding points'],
					['metric' => 'count', 'label' => 'Accounts'],
				],
			],
			['type' => 'loyalty']
		);

		$this->assertSame(['columns' => ['Outstanding points', 'Accounts'], 'rows' => [[5500, 6]]], $data['table']);
		$this->assertSame(1, $data['groupCount']);
		$this->assertSame([['key' => 'Total', 'value' => 5500]], $data['groups']);
		$this->assertCount(2, $this->sent);
		$this->assertSame('sum', $this->sent[0]->metric);
		$this->assertSame(['type' => 'loyalty'], $this->sent[0]->filter);
	}

	public function testACalculatedMetricIsEvaluatedOverUngroupedAggregationsAndRounded(): void {
		$section = $this->section(['earned' => 10, 'redeemed' => 3]);

		$data = $section->data(
			['type' => 'total', 'title' => 'Points', 'metrics' => [['expression' => 'SUM(earned) / SUM(redeemed)', 'as' => 'ratio', 'decimals' => 2]]],
			[]
		);

		$this->assertSame([[3.33]], $data['table']['rows']);
		$this->assertSame('Points', $data['groups'][0]['key']);
	}

	public function testAFunctionThatNeedsAPerObjectReadIsRefusedAtRender(): void {
		$section = $this->section([]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot be used in a total section');
		$section->data(['type' => 'total', 'metrics' => [['expression' => "DATEDIFF(closed, opened, 'days')"]]], []);
	}

	public function testAPercentileIsRefusedAtRenderNamingTheFunction(): void {
		$section = $this->section([]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot be used in a total section');
		$section->data(['type' => 'total', 'metrics' => [['expression' => 'MEDIAN(amount)']]], []);
	}

	public function testAMetricWithAConditionIsSentWithItAddedToTheFilter(): void {
		$section = $this->section(['total' => 40]);

		$data = $section->data(['type' => 'total', 'metrics' => [['expression' => "SUM(total, status='paid')"]]], ['type' => 'invoice']);

		$this->assertSame([[40.0]], $data['table']['rows']);
		$this->assertSame('sum', $this->sent[0]->metric);
		$this->assertSame('paid', $this->sent[0]->filter['status'] ?? null);
		$this->assertSame('invoice', $this->sent[0]->filter['type'] ?? null);
	}

	public function testADivisionByZeroLeavesTheCellEmpty(): void {
		$section = $this->section(['earned' => 10, 'redeemed' => 0]);

		$data = $section->data(['type' => 'total', 'metrics' => [['expression' => 'SUM(earned) / SUM(redeemed)']]], []);

		$this->assertSame([[null]], $data['table']['rows']);
	}

	public function testAConditionTheExpressionLanguageCannotReadIsRefusedWhenChecked(): void {
		$section = $this->section([]);

		try {
			ReportTotalSection::assertSection(['type' => 'total', 'metrics' => [['expression' => 'SUM(currentBalance, currentBalance>0)']]]);
			$this->fail('An unreadable condition must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertNotSame('', $e->getMessage());
		}

		$this->assertSame([], $this->sent, 'validation sends no query');
	}

	public function testAnotherSectionTypeIsNotChecked(): void {
		ReportTotalSection::assertSection(['type' => 'grouped', 'metrics' => [['metric' => 'median']]]);

		$this->addToAssertionCount(1);
	}

	public function testAMalformedMetricListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		ReportTotalSection::assertSection(['type' => 'total', 'metrics' => [['metric' => 'median']]]);
	}
}
