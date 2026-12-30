<?php

/**
 * An aggregate of a key inside a metadata column, such as AVG(@self.quality.score),
 * is taken over per-object values, because the aggregation runner reads columns only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueAggregate;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class ReportValueAggregateTest extends TestCase {
	/**
	 * The fields the row reader was asked for.
	 *
	 * @var list<string|null>
	 */
	private array $asked = [];

	/**
	 * A section query whose row reader answers `$values` and whose runner must not be asked.
	 *
	 * @param array<int, float> $values The per-object values.
	 *
	 * @return ReportSectionQuery
	 */
	private function sectionQuery(array $values): ReportSectionQuery {
		$this->asked = [];
		$dates = $this->getMockBuilder(ReportDateDifference::class)->disableOriginalConstructor()->onlyMethods(['values'])->getMock();
		$dates->method('values')->willReturnCallback(function (ReportValueSpan $span) use ($values): array {
			$this->asked[] = $span->field();
			return $values;
		});

		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method($this->anything());

		return new ReportSectionQuery(
			new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)),
			new ReportObjectMetrics($dates, $this->createMock(ReportFieldProduct::class))
		);
	}//end sectionQuery()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'catalogue', 'schema' => 'product']], []);
	}//end source()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-12-31');
	}//end period()

	public function testTheAverageOfAScoreInsideTheQualityColumnIsReadPerObject(): void {
		$query = $this->sectionQuery([0.9, 0.6, 0.2, 0.75]);
		$data = $query->data(self::source(), ['type' => 'metric', 'expression' => 'AVG(@self.quality.score)', 'decimals' => 4], self::period());

		self::assertSame(0.6125, $data['groups'][0]['value']);
		self::assertSame(['@self.quality.score'], $this->asked);
	}//end testTheAverageOfAScoreInsideTheQualityColumnIsReadPerObject()

	public function testSumMinAndMaxOfTheScore(): void {
		$query = $this->sectionQuery([0.9, 0.6, 0.2]);

		$sum = $query->data(self::source(), ['type' => 'metric', 'expression' => 'SUM(@self.quality.score)', 'decimals' => 2], self::period());
		$min = $query->data(self::source(), ['type' => 'metric', 'expression' => 'MIN(@self.quality.score)', 'decimals' => 2], self::period());
		$max = $query->data(self::source(), ['type' => 'metric', 'expression' => 'MAX(@self.quality.score)', 'decimals' => 2], self::period());

		self::assertSame(1.7, $sum['groups'][0]['value']);
		self::assertSame(0.2, $min['groups'][0]['value']);
		self::assertSame(0.9, $max['groups'][0]['value']);
	}//end testSumMinAndMaxOfTheScore()

	public function testNoValuesGiveANullAverageAndAZeroCount(): void {
		$aggregate = new ReportValueAggregate();

		self::assertNull($aggregate->of(metric: 'avg', values: []));
		self::assertNull($aggregate->of(metric: 'max', values: []));
		self::assertSame(0.0, $aggregate->of(metric: 'count', values: []));
		self::assertSame(0.0, $aggregate->of(metric: 'sum', values: []));
		self::assertSame(1.5, $aggregate->of(metric: 'sum', values: [0.5, 1.0]));
	}//end testNoValuesGiveANullAverageAndAZeroCount()

	public function testOnlyAKeyInsideAMetadataColumnIsReadPerObject(): void {
		$aggregate = new ReportValueAggregate();

		self::assertTrue($aggregate->appliesTo(metric: 'avg', field: '@self.quality.score'));
		self::assertFalse($aggregate->appliesTo(metric: 'avg', field: '@self.created'));
		self::assertFalse($aggregate->appliesTo(metric: 'avg', field: 'amount'));
		self::assertFalse($aggregate->appliesTo(metric: 'avg', field: null));
		self::assertFalse($aggregate->appliesTo(metric: 'count_distinct', field: '@self.quality.score'));
	}//end testOnlyAKeyInsideAMetadataColumnIsReadPerObject()

	public function testAnotherAggregateIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportValueAggregate())->of(metric: 'count_distinct', values: [1.0]);
	}//end testAnotherAggregateIsRefused()
}//end class
