<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

/**
 * ReportSectionQuery::data for series sections and DATEDIFF metrics with a date reader.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportSectionQueryCoverageTest extends TestCase {

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], ['filters' => ['status' => 'open']]);
	}//end source()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-03-31');
	}//end period()

	public function testASeriesSectionFillsEveryMonthOfThePeriodAndLabelsIt(): void {
		$schema = new Schema();
		$validated = AggregationQuery::create(metric: AggregationQuery::METRIC_COUNT, field: null, filter: [], layout: null);

		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->once())->method('findSchema')->with('case', 'zaken')->willReturn($schema);
		$runner->expects($this->once())->method('runAdhocByRef')
			->with('zaken', 'case', $this->identicalTo($validated))
			->willReturn(['groups' => [['key' => '2026-02-01T00:00:00Z', 'value' => 5]]]);

		$validator = $this->createMock(TimeseriesRequestValidator::class);
		$validator->expects($this->once())->method('validate')
			->with(
				$this->callback(function (array $input): bool {
					$this->assertSame('ingediend', $input['field']);
					$this->assertSame('month', $input['interval']);
					$this->assertSame('2026-01-01', $input['from']);
					$this->assertSame('2026-04-01', $input['to']);
					$this->assertSame(AggregationQuery::METRIC_COUNT, $input['metric']);
					$this->assertNull($input['metricField']);
					$this->assertSame(['status' => 'open'], $input['filter']);
					$this->assertFalse($input['cumulative']);
					return true;
				}),
				$this->identicalTo($schema)
			)
			->willReturn($validated);

		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $validator));
		$data = $query->data(self::source(), ['type' => 'series', 'interval' => 'MONTH'], self::period());

		$this->assertSame(['2026-01', '2026-02', '2026-03'], array_column($data['groups'], 'key'));
		$this->assertSame([0, 5, 0], array_column($data['groups'], 'value'));
	}//end testASeriesSectionFillsEveryMonthOfThePeriodAndLabelsIt()

	public function testASeriesSectionDefaultsToMonthAndKeepsAnUnparsableKey(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn(new Schema());
		$runner->method('runAdhocByRef')->willReturn(['groups' => [['key' => 'odd', 'value' => 1], ['value' => 2]]]);
		$validator = $this->createMock(TimeseriesRequestValidator::class);
		$validator->expects($this->once())->method('validate')
			->with($this->callback(static fn (array $input): bool => $input['interval'] === 'month'), $this->anything())
			->willReturn(AggregationQuery::create(metric: AggregationQuery::METRIC_COUNT, field: null, filter: [], layout: null));

		$data = (new ReportSectionQuery(new AggregationControllerServices($runner, $validator)))
			->data(self::source(), ['type' => 'series'], self::period());

		$keys = array_column($data['groups'], 'key');
		$this->assertSame(['2026-01', '2026-02', '2026-03'], array_slice($keys, 0, 3));
		$this->assertContains('odd', $keys, 'a bucket outside the computed months is kept, its key unchanged');
	}//end testASeriesSectionDefaultsToMonthAndKeepsAnUnparsableKey()

	public function testADateDifferenceAsksTheDateReaderWithThePeriodFilter(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$dates = $this->createMock(ReportDateDifference::class);
		$dates->expects($this->once())->method('average')
			->with(
				$this->isInstanceOf(ReportSectionSource::class),
				$this->callback(
					static fn (array $call): bool => $call['filter'] === ['status' => 'open', 'ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']]
						&& $call['args']['unit'] === 'days'
				)
			)
			->willReturn(4.256);

		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), new \OCA\OpenRegister\Search\Service\Reporting\ReportComputedSections(new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics($dates, $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class))));
		$data = $query->data(self::source(), ['type' => 'metric', 'title' => 'Doorlooptijd', 'expression' => "DATEDIFF(@self.updated, @self.created, 'days')", 'decimals' => 2], self::period());

		$this->assertSame([['key' => 'Doorlooptijd', 'value' => 4.26]], $data['groups']);
		$this->assertSame(4.26, $data['metric']['value']);
	}//end testADateDifferenceAsksTheDateReaderWithThePeriodFilter()

	public function testADateDifferenceWithNoMatchingObjectsIsNull(): void {
		$dates = $this->createMock(ReportDateDifference::class);
		$dates->method('average')->willReturn(null);
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), new \OCA\OpenRegister\Search\Service\Reporting\ReportComputedSections(new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics($dates, $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class))));

		$data = $query->data(self::source(), ['type' => 'metric', 'expression' => "DATEDIFF(@self.updated, @self.created, 'days')"], self::period());

		$this->assertNull($data['metric']['value']);
		$this->assertNull($data['groups'][0]['value']);
	}//end testADateDifferenceWithNoMatchingObjectsIsNull()
}//end class
