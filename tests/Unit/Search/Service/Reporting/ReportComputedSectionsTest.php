<?php

/**
 * ReportComputedSectionsTest
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportComputedSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSpan;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatusHistory;
use PHPUnit\Framework\TestCase;

/**
 * Calculated metric and status history sections, apart from the plain aggregations.
 */
class ReportComputedSectionsTest extends TestCase {

	/**
	 * A source on the zaken register's cases.
	 *
	 * @param array<string, mixed> $section Extra section keys.
	 *
	 * @return ReportSectionSource The source.
	 */
	private static function source(array $section = []): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], $section);
	}//end source()

	public function testAMetricRunsEachAggregationThroughTheMeasureWithThePeriodFilter(): void {
		$seen  = [];
		$scope = new ReportSectionScope(source: self::source(), filter: ['status' => 'open']);
		$data  = (new ReportComputedSections())->metricData(
			section: ['type' => 'metric', 'key' => 'share', 'expression' => 'COUNT(*) / 8', 'decimals' => 2, 'unit' => '%'],
			scope: $scope,
			measure: static function (array $measure) use (&$seen): int {
				$seen[] = $measure;
				return 3;
			}
		);

		$this->assertSame([['key' => 'share', 'value' => 0.38]], $data['groups']);
		$this->assertSame(0.38, $data['metric']['value']);
		$this->assertSame(2, $data['metric']['decimals']);
		$this->assertSame('%', $data['metric']['unit']);
		$this->assertCount(1, $seen);
		$this->assertSame('count', $seen[0]['metric']);
		$this->assertSame('open', $seen[0]['filter']['status']);
	}//end testAMetricRunsEachAggregationThroughTheMeasureWithThePeriodFilter()

	public function testAMetricWithoutATitleOrKeyIsNamedMetricAndItsDecimalsAreClamped(): void {
		$data = (new ReportComputedSections())->metricData(
			section: ['type' => 'metric', 'expression' => 'COUNT(*) / 3', 'decimals' => 9],
			scope: new ReportSectionScope(source: self::source(), filter: []),
			measure: static fn (array $measure): int => 1
		);

		$this->assertSame('Metric', $data['groups'][0]['key']);
		$this->assertSame(6, $data['metric']['decimals']);
		$this->assertSame(0.333333, $data['metric']['value']);
	}//end testAMetricWithoutATitleOrKeyIsNamedMetricAndItsDecimalsAreClamped()

	public function testAStatusHistorySectionWithoutAReaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A status history section is not available here');

		(new ReportComputedSections())->statusHistoryGroups(
			section: ['type' => 'grouped'],
			span: new ReportSectionSpan(source: self::source(['statusHistory' => 'status']), period: new ReportPeriod('2026-01-01', '2026-03-31'))
		);
	}//end testAStatusHistorySectionWithoutAReaderIsRefused()

	public function testAStatusHistorySectionIsAnsweredByTheReaderOverThePeriodNarrowedFilter(): void {
		$source  = self::source(['statusHistory' => 'status']);
		$period  = new ReportPeriod('2026-01-01', '2026-03-31');
		$history = $this->createMock(ReportStatusHistory::class);
		$span    = new ReportSectionSpan(source: $source, period: $period);
		$history->expects($this->once())->method('groups')
			->with($span, ['type' => 'grouped'])
			->willReturn([['key' => 'open → closed', 'value' => 4]]);

		$groups = (new ReportComputedSections(history: $history))->statusHistoryGroups(section: ['type' => 'grouped'], span: $span);

		$this->assertSame(['gte' => '2026-01-01', 'lt' => '2026-04-01'], $span->narrowedFilter()[$source->dateField]);

		$this->assertSame([['key' => 'open → closed', 'value' => 4]], $groups);
	}//end testAStatusHistorySectionIsAnsweredByTheReaderOverThePeriodNarrowedFilter()
	public function testWithinAndGroupsAreAnsweredFromTheRenderedSectionsNotTheMeasure(): void {
		$scope = new ReportSectionScope(
			source: self::source(),
			filter: [],
			sets: ['complete' => ['within' => 9, 'groups' => 3], 'recent' => ['within' => 4, 'groups' => 1]]
		);
		$data  = (new ReportComputedSections())->metricData(
			section: ['type' => 'metric', 'key' => 'done', 'expression' => 'GROUPS(complete) / WITHIN(recent) * 100', 'decimals' => 0],
			scope: $scope,
			measure: function (array $measure): int {
				$this->fail('WITHIN and GROUPS must not run an aggregation');
			}
		);

		$this->assertSame(75.0, $data['metric']['value']);
	}//end testWithinAndGroupsAreAnsweredFromTheRenderedSectionsNotTheMeasure()

	public function testSumproductIsAnsweredByTheObjectReaderWithTheScopeFilter(): void {
		$reader = $this->createMock(ReportObjectMetrics::class);
		$reader->expects($this->once())->method('answer')
			->with(
				$this->isInstanceOf(ReportSectionSource::class),
				$this->callback(
					static fn (array $call): bool => $call['metric'] === 'sumproduct' && $call['filter'] === ['status' => 'open']
				)
			)
			->willReturn(12.5);

		$data = (new ReportComputedSections(objects: $reader))->metricData(
			section: ['type' => 'metric', 'expression' => 'SUMPRODUCT(price, amount)'],
			scope: new ReportSectionScope(source: self::source(), filter: ['status' => 'open']),
			measure: function (array $measure): int {
				$this->fail('SUMPRODUCT must not run an aggregation');
			}
		);

		$this->assertSame(12.5, $data['metric']['value']);
	}//end testSumproductIsAnsweredByTheObjectReaderWithTheScopeFilter()

	public function testDatediffWithoutAnObjectReaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('DATEDIFF is not available here');

		(new ReportComputedSections())->metricData(
			section: ['type' => 'metric', 'expression' => 'DATEDIFF(@self.updated, @self.created)'],
			scope: new ReportSectionScope(source: self::source(), filter: []),
			measure: static fn (array $measure): int => 1
		);
	}//end testDatediffWithoutAnObjectReaderIsRefused()

	public function testASectionWithoutAnExpressionIsRefusedAsAnEmptyExpression(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportComputedSections())->metricData(
			section: ['type' => 'metric'],
			scope: new ReportSectionScope(source: self::source(), filter: []),
			measure: static fn (array $measure): int => 1
		);
	}//end testASectionWithoutAnExpressionIsRefusedAsAnEmptyExpression()
}//end class
