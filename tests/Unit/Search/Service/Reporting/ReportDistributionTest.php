<?php

/**
 * Percentiles and histograms over per-object values: MEDIAN and P<n> in a
 * calculated metric, and the histogram section with its buckets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportDistribution;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

final class ReportDistributionTest extends TestCase {

	/** @var list<array{0: string|null, 1: array<string, mixed>}> */
	private array $asked = [];

	/**
	 * A section query whose row reader answers `$values` for every request.
	 *
	 * @param array<int, float> $values The per-object values.
	 *
	 * @return ReportSectionQuery
	 */
	private function sectionQuery(array $values): ReportSectionQuery {
		$this->asked = [];
		$dates = $this->getMockBuilder(ReportDateDifference::class)->disableOriginalConstructor()->onlyMethods(['values'])->getMock();
		$dates->method('values')->willReturnCallback(function (ReportValueSpan $span) use ($values): array {
			$dateFields = [];
			if ($span->field() === null) {
				$dateFields = ['later' => $span->later(), 'earlier' => $span->earlier(), 'unit' => $span->unit()];
			}

			$this->asked[] = [$span->field(), $dateFields];
			return $values;
		});

		return new ReportSectionQuery(
			new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)),
			new ReportObjectMetrics($dates, $this->createMock(ReportFieldProduct::class))
		);
	}//end sectionQuery()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'cases', 'schema' => 'case'], 'dateField' => 'startedAt'], []);
	}//end source()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-12-31');
	}//end period()

	public function testMedianAndP90EqualAReferenceCalculation(): void {
		// Throughput times in days. Reference (PERCENTILE.INC): sorted 1 2 3 4 5 8 13 21 34 55;
		// median = (5 + 8) / 2 = 6.5; P90 at rank 0.9 * 9 = 8.1 = 34 + 0.1 * (55 - 34) = 36.1.
		$values = [13.0, 1.0, 55.0, 2.0, 8.0, 3.0, 34.0, 5.0, 21.0, 4.0];
		$query = $this->sectionQuery($values);

		$medianSection = ['type' => 'metric', 'expression' => 'MEDIAN(DATEDIFF(closedAt, startedAt))', 'decimals' => 2];
		$p90Section = ['type' => 'metric', 'expression' => "P90(DATEDIFF(closedAt, startedAt, 'days'))", 'decimals' => 2];
		$median = $query->data(self::source(), $medianSection, self::period());
		$p90 = $query->data(self::source(), $p90Section, self::period());

		$this->assertSame(6.5, $median['groups'][0]['value']);
		$this->assertSame(36.1, $p90['groups'][0]['value']);
		$this->assertSame([null, ['later' => 'closedAt', 'earlier' => 'startedAt', 'unit' => 'days']], $this->asked[0]);
	}//end testMedianAndP90EqualAReferenceCalculation()

	public function testAPercentileOfANumericFieldAndOfNoValues(): void {
		$data = $this->sectionQuery([10.0, 20.0, 30.0, 40.0])->data(self::source(), ['type' => 'metric', 'expression' => 'p25(amount)'], self::period());
		$this->assertSame(17.5, $data['groups'][0]['value']);
		$this->assertSame('amount', $this->asked[0][0]);

		$none = $this->sectionQuery([])->data(self::source(), ['type' => 'metric', 'expression' => 'MEDIAN(amount)'], self::period());
		$this->assertNull($none['groups'][0]['value']);
	}//end testAPercentileOfANumericFieldAndOfNoValues()

	/**
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function testAgeBucketsCountEveryObjectOnceAndAddUpToTheTotal(): void {
		$ages = [0.0, 3.5, 6.9, 7.0, 7.2, 29.9, 30.0, 45.0, 89.99, 90.0, 365.0];
		$section = ['type' => 'histogram', 'dates' => ['later' => 'TODAY', 'earlier' => 'startedAt', 'unit' => 'days'], 'buckets' => [7, 30, 90]];
		$data = $this->sectionQuery($ages)->data(self::source(), $section, self::period());

		// Rounded down to whole days: 6.9 is 6 (under 7), 7.2 is 7 and 29.9 is 29 (7-29), 89.99 is 89 (30-89).
		$this->assertSame(
			[['key' => 'under 7', 'value' => 3], ['key' => '7-29', 'value' => 3], ['key' => '30-89', 'value' => 3], ['key' => '90+', 'value' => 2]],
			$data['groups']
		);
		$this->assertSame(count($ages), array_sum(array_column($data['groups'], 'value')));
		$this->assertSame([null, ['later' => 'TODAY', 'earlier' => 'startedAt', 'unit' => 'days']], $this->asked[0]);
	}//end testAgeBucketsCountEveryObjectOnceAndAddUpToTheTotal()

	/**
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function testAFieldHistogramKeepsFractionsAndLabelsItsBucketsToUnder(): void {
		$section = ['type' => 'histogram', 'field' => 'score', 'buckets' => [7, 30, 90]];
		$data = $this->sectionQuery([6.99, 7.0, 29.99, 30.0, 90.0])->data(self::source(), $section, self::period());

		$this->assertSame(
			[['key' => 'under 7', 'value' => 1], ['key' => '7 to under 30', 'value' => 2], ['key' => '30 to under 90', 'value' => 1], ['key' => '90+', 'value' => 1]],
			$data['groups']
		);
	}//end testAFieldHistogramKeepsFractionsAndLabelsItsBucketsToUnder()

	public function testAHistogramOverAFieldWithBoundsThatAreNotWhole(): void {
		$section = ['type' => 'histogram', 'field' => 'score', 'buckets' => [1, 2.5]];
		$data = $this->sectionQuery([0.5, 1.5, 2.5])->data(self::source(), $section, self::period());
		$this->assertSame([['key' => 'under 1', 'value' => 1], ['key' => '1 to under 2.5', 'value' => 1], ['key' => '2.5+', 'value' => 1]], $data['groups']);
	}//end testAHistogramOverAFieldWithBoundsThatAreNotWhole()

	public function testWholeBucketsWithBoundsThatAreNotWholeNameTheDaysTheyHold(): void {
		$groups = (new ReportDistribution())->wholeHistogram([7.0, 7.9, 8.0, 9.0], [7.5, 8.5, 9.5]);

		// 7.9 is 7 (under 7.5); 8 is the only whole day from 7.5 to under 8.5; 9 from 8.5 to under 9.5.
		$this->assertSame(
			[['key' => 'under 7.5', 'value' => 2], ['key' => '8', 'value' => 1], ['key' => '9', 'value' => 1], ['key' => '9.5+', 'value' => 0]],
			$groups
		);
		$this->assertSame('7.2 to under 7.5', (new ReportDistribution())->wholeHistogram([], [7.2, 7.5, 8])[1]['key'], 'a bucket with no whole day keeps its bounds');
	}//end testWholeBucketsWithBoundsThatAreNotWholeNameTheDaysTheyHold()

	public function testAHistogramNeedsAscendingBucketsAndAValueToCount(): void {
		foreach ([[], [30, 7], ['7'], null] as $buckets) {
			try {
				(new ReportDistribution())->bounds($buckets);
				$this->fail('bounds accepted');
			} catch (InvalidArgumentException $refused) {
				$this->assertStringContainsString('ascending numbers', $refused->getMessage());
			}
		}

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Name a `field`');
		$this->sectionQuery([])->data(self::source(), ['type' => 'histogram', 'buckets' => [1]], self::period());
	}//end testAHistogramNeedsAscendingBucketsAndAValueToCount()

	public function testWithoutARowReaderPerObjectValuesAreRefused(): void {
		$query = new ReportSectionQuery(
			new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class))
		);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not available here');
		$query->data(self::source(), ['type' => 'metric', 'expression' => 'MEDIAN(amount)'], self::period());
	}//end testWithoutARowReaderPerObjectValuesAreRefused()

	public function testPercentileNamesParseAndOthersAreRefused(): void {
		$ranks = [];
		$capture = static function (string $metric, ?string $field, array $filter, array $dates, ?int $rank) use (&$ranks): int {
			$ranks[] = [$metric, $rank];
			return 1;
		};
		(new ReportMetricExpression('MEDIAN(a) + P1(a) + P99(a)'))->evaluate($capture);
		$this->assertSame([['percentile', 50], ['percentile', 1], ['percentile', 99]], $ranks);

		foreach (['P0(a)', 'P100(a)', 'MEDIAN()', 'MEDIAN(a, b)'] as $expression) {
			try {
				new ReportMetricExpression($expression);
				$this->fail(sprintf('"%s" parsed', $expression));
			} catch (InvalidArgumentException $refused) {
				$this->assertNotSame('', $refused->getMessage());
			}
		}
	}//end testPercentileNamesParseAndOthersAreRefused()

	public function testThePercentileOfOneValueIsThatValue(): void {
		$this->assertSame(4.0, (new ReportDistribution())->percentile([4.0], 90));
		$this->assertNull((new ReportDistribution())->percentile([], 50));
	}//end testThePercentileOfOneValueIsThatValue()

	/**
	 * The early histogram check refuses what cannot be counted and lets every other section type pass.
	 *
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function testTheEarlyCheckRefusesOnlyMalformedHistograms(): void {
		$distribution = new ReportDistribution();
		$refused      = [
			['type' => 'histogram', 'field' => 'a', 'buckets' => [30, 7]],
			['type' => 'histogram', 'buckets' => [7]],
			['type' => 'histogram', 'field' => '', 'buckets' => [7]],
			['type' => 'histogram', 'dates' => 'TODAY', 'buckets' => [7]],
		];
		foreach ($refused as $section) {
			try {
				$distribution->assertHistogram($section);
				$this->fail('accepted: '.json_encode($section));
			} catch (InvalidArgumentException $refusal) {
				$this->assertNotSame('', $refusal->getMessage());
			}
		}

		$distribution->assertHistogram(['type' => 'histogram', 'field' => 'a', 'buckets' => [7, 30]]);
		$distribution->assertHistogram(['type' => 'histogram', 'dates' => ['later' => 'TODAY', 'earlier' => 'startedAt'], 'buckets' => [7]]);
		$distribution->assertHistogram(['type' => 'metric', 'expression' => 'COUNT(*)']);
		$distribution->assertHistogram(['groupBy' => 'x']);
	}//end testTheEarlyCheckRefusesOnlyMalformedHistograms()
}//end class
