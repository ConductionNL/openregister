<?php

/**
 * Tests for ReportRelationRowMetrics: totals and series counts over rows read through a relation path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowMetrics::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationAggregates::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods::class)]
class ReportRelationRowMetricsTest extends TestCase {
	private ReportRelationGroups&MockObject $groups;

	private ReportRelationRowMetrics $metrics;

	/** @var array<string, mixed>|null The read the last filledRows call was given. */
	private ?array $read = null;

	protected function setUp(): void {
		parent::setUp();
		$this->groups  = $this->createMock(ReportRelationGroups::class);
		$this->metrics = new ReportRelationRowMetrics(groups: $this->groups);
	}//end setUp()

	private function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['type' => 'objects', 'register' => 'crm', 'schema' => 'lead']],
			section: []
		);
	}//end source()

	/**
	 * @param array<int, array<string, mixed>> $rows The rows the groups read returns.
	 *
	 * @return void
	 */
	private function rows(array $rows): void {
		$this->groups->method('filledRows')->willReturnCallback(
			function (ReportSectionSource $source, array $read) use ($rows): array {
				$this->read = $read;
				return $rows;
			}
		);
	}//end rows()

	public function testACountTotalAddsOnePerRowAndReadsNoField(): void {
		$this->rows([['id' => 1], ['id' => 2], ['id' => 3]]);

		$total = $this->metrics->total(source: $this->source(), call: ['section' => [], 'filter' => ['status' => 'open']]);

		self::assertSame(3, $total);
		self::assertNull($this->read['field']);
		self::assertSame(['status' => 'open'], $this->read['filter']);
	}//end testACountTotalAddsOnePerRowAndReadsNoField()

	public function testASumTotalAddsTheNumbersOfTheNamedFieldAndSkipsTheRest(): void {
		$this->rows([['amount' => 10], ['amount' => 2.5], ['amount' => 'n/a'], ['other' => 4]]);

		$total = $this->metrics->total(source: $this->source(), call: ['section' => ['metric' => 'sum', 'field' => 'amount'], 'filter' => []]);

		self::assertSame(12.5, $total);
		self::assertSame('amount', $this->read['field']);
	}//end testASumTotalAddsTheNumbersOfTheNamedFieldAndSkipsTheRest()

	public function testAnAverageMinimumAndMaximumReadTheNumbersOfTheField(): void {
		$this->rows([['amount' => 2], ['amount' => 6]]);
		$call = static fn (string $metric): array => ['section' => ['metric' => $metric, 'field' => 'amount'], 'filter' => []];

		self::assertSame(4.0, $this->metrics->total(source: $this->source(), call: $call('avg')));
		self::assertSame(2, $this->metrics->total(source: $this->source(), call: $call('min')));
		self::assertSame(6, $this->metrics->total(source: $this->source(), call: $call('max')));
	}//end testAnAverageMinimumAndMaximumReadTheNumbersOfTheField()

	public function testAnAverageOverNoNumbersIsNull(): void {
		$this->rows([['amount' => 'n/a']]);

		$total = $this->metrics->total(source: $this->source(), call: ['section' => ['metric' => 'avg', 'field' => 'amount'], 'filter' => []]);

		self::assertNull($total);
	}//end testAnAverageOverNoNumbersIsNull()

	public function testAFieldMetricWithoutAPlainFieldIsRefused(): void {
		$this->groups->expects($this->never())->method('filledRows');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('needs a plain "field"');

		$this->metrics->total(source: $this->source(), call: ['section' => ['metric' => 'sum'], 'filter' => []]);
	}//end testAFieldMetricWithoutAPlainFieldIsRefused()

	public function testAnUnknownMetricIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('supports the metrics count, sum, avg, min and max');

		$this->metrics->total(source: $this->source(), call: ['section' => ['metric' => 'median', 'field' => 'amount'], 'filter' => []]);
	}//end testAnUnknownMetricIsRefused()

	public function testSeriesCountsBucketTheRowsByTheirPlainDateAtTheGap(): void {
		$this->rows([
			['createdAt' => '2026-01-05T10:00:00+00:00'],
			['createdAt' => '2026-01-20T10:00:00+00:00'],
			['createdAt' => '2026-02-03T10:00:00+00:00'],
			['createdAt' => ''],
			['other' => 'x'],
		]);

		$counts = $this->metrics->seriesCounts(source: $this->source(), call: ['dateField' => 'createdAt', 'gap' => 'month', 'filter' => []]);

		self::assertSame(['2026-01' => 2, '2026-02' => 1], $counts);
		self::assertSame('createdAt', $this->read['field']);
	}//end testSeriesCountsBucketTheRowsByTheirPlainDateAtTheGap()

	public function testSeriesCountsReadNoPlainDateFieldWhenTheDateIsThroughARelation(): void {
		$this->rows([]);

		$counts = $this->metrics->seriesCounts(source: $this->source(), call: ['dateField' => 'case.openedAt', 'gap' => 'day', 'filter' => []]);

		self::assertSame([], $counts);
		self::assertNull($this->read['field']);
	}//end testSeriesCountsReadNoPlainDateFieldWhenTheDateIsThroughARelation()
}//end class
