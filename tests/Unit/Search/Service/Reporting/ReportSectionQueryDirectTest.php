<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

/**
 * ReportSectionQuery::data, called directly: the query each section type sends and how
 * the answer becomes the section's groups.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportSectionQueryDirectTest extends TestCase {

	/** @var list<array{0: string, 1: string, 2: AggregationQuery}> */
	private array $sent = [];

	private function query(array $answer): ReportSectionQuery {
		$this->sent = [];
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(function (string $registerRef, string $schemaRef, AggregationQuery $query) use ($answer): array {
			$this->sent[] = [$registerRef, $schemaRef, $query];
			return $answer;
		});
		return new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}//end query()

	private static function source(array $section = []): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], $section);
	}//end source()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-03-31');
	}//end period()

	public function testATotalIsOneNumberUnderItsTitleCountedInThePeriod(): void {
		$section = ['type' => 'total', 'title' => 'Open zaken'];
		$data = $this->query(['count' => 12])->data(self::source(), $section, self::period());

		$this->assertSame(['groups' => [['key' => 'Open zaken', 'value' => 12]]], $data);
		[$register, $schema, $sent] = $this->sent[0];
		$this->assertSame(['zaken', 'case'], [$register, $schema]);
		$this->assertSame(AggregationQuery::METRIC_COUNT, $sent->metric);
		$this->assertNull($sent->field);
		$this->assertSame(['ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']], $sent->filter);
		$this->assertNull($sent->groupBy);
	}//end testATotalIsOneNumberUnderItsTitleCountedInThePeriod()

	public function testATotalWithoutTitleIsTotalAndAStringAnswerIsANumber(): void {
		$data = $this->query(['value' => '3.5'])->data(self::source(), ['type' => 'total', 'metric' => 'sum', 'field' => 'bedrag'], self::period());
		$this->assertSame(['groups' => [['key' => 'Total', 'value' => 3.5]]], $data);
		$this->assertSame('sum', $this->sent[0][2]->metric);
		$this->assertSame('bedrag', $this->sent[0][2]->field);
	}//end testATotalWithoutTitleIsTotalAndAStringAnswerIsANumber()

	public function testANoAnswerTotalIsZeroACountIgnoresAFieldAndASumNeedsANamedOne(): void {
		$data = $this->query([])->data(self::source(), ['type' => 'total', 'field' => 'bedrag'], self::period());
		$this->assertSame(0, $data['groups'][0]['value']);
		$this->assertNull($this->sent[0][2]->field, 'COUNT reads no field');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('aggregation metric "sum" MUST specify a field');
		$this->query([])->data(self::source(), ['type' => 'total', 'metric' => 'sum', 'field' => ['not', 'a', 'name']], self::period());
	}//end testANoAnswerTotalIsZeroACountIgnoresAFieldAndASumNeedsANamedOne()

	public function testAGroupedSectionGroupsOnItsFieldAndKeepsListedRows(): void {
		$data = $this->query(['groups' => [['key' => 'open', 'value' => 2]]])->data(
			self::source(),
			['groupBy' => 'status', 'rows' => ['open', 'gesloten']],
			self::period()
		);

		$this->assertSame(['field' => 'status'], $this->sent[0][2]->groupBy);
		$this->assertSame(['open', 'gesloten'], array_column($data['groups'], 'key'));
		$this->assertSame([2, 0], array_column($data['groups'], 'value'));
	}//end testAGroupedSectionGroupsOnItsFieldAndKeepsListedRows()

	public function testAGroupedSectionWithALimitKeepsTheTopGroupsAndSumsTheRest(): void {
		$groups = [['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 7], ['key' => 'c', 'value' => 4], ['key' => 'd', 'value' => 2]];
		$data = $this->query(['groups' => $groups])->data(
			self::source(),
			['groupBy' => 'onderwerp', 'orderBy' => 'value', 'direction' => 'desc', 'limit' => 2, 'other' => 'Overig'],
			self::period()
		);

		$this->assertSame(['b', 'c', 'Overig'], array_column($data['groups'], 'key'));
		$this->assertSame([7, 4, 3], array_column($data['groups'], 'value'));
	}//end testAGroupedSectionWithALimitKeepsTheTopGroupsAndSumsTheRest()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-count-distinct-values
	 */
	public function testAGroupedSectionMayCountDistinctValuesPerGroup(): void {
		$data = $this->query(['groups' => [['key' => 'u1', 'value' => 1], ['key' => 'u2', 'value' => 3]]])->data(
			self::source(),
			['groupBy' => 'userId', 'metric' => 'count_distinct', 'field' => 'lessonSlug'],
			self::period()
		);

		$sent = $this->sent[0][2];
		$this->assertSame([AggregationQuery::METRIC_COUNT_DISTINCT, 'lessonSlug'], [$sent->metric, $sent->field]);
		$this->assertSame(['field' => 'userId'], $sent->groupBy);
		$this->assertSame([1, 3], array_column($data['groups'], 'value'));
	}//end testAGroupedSectionMayCountDistinctValuesPerGroup()

	public function testAGroupedCountHidesSmallGroupsWhenTheSectionSetsAMinimum(): void {
		$data = $this->query(['groups' => [['key' => 'a', 'value' => 3], ['key' => 'b', 'value' => 40], ['key' => 'c', 'value' => 9]]])->data(
			self::source(),
			['groupBy' => 'kanaal', 'minGroupSize' => 5],
			self::period()
		);

		$this->assertSame(['< 5', 40, '< 5'], array_column($data['groups'], 'value'));
		$this->assertSame([true, null, true], array_map(static fn (array $group): ?bool => $group['suppressed'] ?? null, $data['groups']));
	}//end testAGroupedCountHidesSmallGroupsWhenTheSectionSetsAMinimum()

	public function testAMinimumGroupSizeIsRefusedBeforeASectionThatCannotHideSmallGroupsRuns(): void {
		$sections = [
			'series' => [self::source(), ['type' => 'series', 'interval' => 'month', 'minGroupSize' => 5]],
			'total' => [self::source(), ['type' => 'total', 'minGroupSize' => 5]],
			'metric' => [self::source(), ['type' => 'metric', 'expression' => 'COUNT(*)', 'minGroupSize' => 5]],
			'pivot' => [self::source(), ['groupBy' => 'kanaal', 'columnBy' => 'status', 'minGroupSize' => 5]],
			'sum' => [self::source(), ['groupBy' => 'kanaal', 'metric' => 'sum', 'field' => 'bedrag', 'minGroupSize' => 5]],
			'status history' => [
				new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case', 'statusHistory' => 'status'], 'dateField' => 'ingediend'], []),
				['groupBy' => 'kanaal', 'minGroupSize' => 5],
			],
		];

		foreach ($sections as $kind => [$source, $section]) {
			try {
				$this->query([])->data($source, $section, self::period());
				$this->fail('A ' . $kind . ' section with minGroupSize must be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString('minGroupSize', $e->getMessage(), $kind);
			}

			$this->assertSame([], $this->sent, 'Nothing runs for a refused ' . $kind . ' section');
		}
	}//end testAMinimumGroupSizeIsRefusedBeforeASectionThatCannotHideSmallGroupsRuns()

	public function testATotalMayCountDistinctValuesAndNeedsAField(): void {
		$data = $this->query(['value' => 4])->data(self::source(), ['type' => 'total', 'metric' => 'count_distinct', 'field' => 'userId'], self::period());
		$this->assertSame(4, $data['groups'][0]['value']);
		$this->assertSame('count_distinct', $this->sent[0][2]->metric);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('aggregation metric "count_distinct" MUST specify a field');
		$this->query([])->data(self::source(), ['type' => 'total', 'metric' => 'count_distinct'], self::period());
	}//end testATotalMayCountDistinctValuesAndNeedsAField()

	public function testAMetricSectionRoundsToItsDecimalsAndNamesItsUnit(): void {
		$data = $this->query(['count' => 3])->data(
			self::source(),
			['type' => 'metric', 'key' => 'share', 'expression' => 'COUNT(*) / 7', 'decimals' => 2, 'unit' => '%'],
			self::period()
		);

		$this->assertSame([['key' => 'share', 'value' => 0.43]], $data['groups']);
		$this->assertSame(2, $data['metric']['decimals']);
		$this->assertSame('%', $data['metric']['unit']);
		$titled = $this->query(['count' => 3])->data(self::source(), ['type' => 'metric', 'key' => 'share', 'title' => 'Aandeel', 'expression' => 'COUNT(*)'], self::period());
		$this->assertSame('Aandeel', $titled['groups'][0]['key'], 'a title wins over the key');
	}//end testAMetricSectionRoundsToItsDecimalsAndNamesItsUnit()

	public function testMetricDecimalsAreClampedToZeroToSix(): void {
		$high = $this->query(['count' => 1])->data(self::source(), ['type' => 'metric', 'expression' => 'COUNT(*) / 3', 'decimals' => 9], self::period());
		$this->assertSame(6, $high['metric']['decimals']);
		$this->assertSame(0.333333, $high['metric']['value']);
		$this->assertSame('Metric', $high['groups'][0]['key']);
		$low = $this->query(['count' => 2])->data(self::source(), ['type' => 'metric', 'expression' => 'COUNT(*) / 3', 'decimals' => -2], self::period());
		$this->assertSame(0, $low['metric']['decimals']);
		$this->assertEquals(1.0, $low['metric']['value']);
	}//end testMetricDecimalsAreClampedToZeroToSix()

	public function testADateDifferenceWithoutTheDateReaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('DATEDIFF is not available here');
		$this->query([])->data(self::source(), ['type' => 'metric', 'expression' => "DATEDIFF(@self.updated, @self.created, 'days')"], self::period());
	}//end testADateDifferenceWithoutTheDateReaderIsRefused()

	/**
	 * DATEDIFF over completed meldingen: the average days between creation and
	 * last update, asked with the section's filter, is the section's one value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#scenario-average-handling-time-calculation
	 */
	public function testTheAverageHandlingTimeIsTheSectionsSingleMetric(): void {
		$asked = [];
		$dates = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class);
		$dates->method('average')->willReturnCallback(
			static function (ReportSectionSource $source, array $call) use (&$asked): float {
				$asked[] = [$call['filter'], $call['args']];
				return 3.25;
			}
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics($dates, $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class)));

		$section = ['type' => 'metric', 'key' => 'doorlooptijd_dagen', 'expression' => "DATEDIFF(@self.updated, @self.created, 'days')", 'filters' => ['status' => 'afgehandeld']];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame([['key' => 'doorlooptijd_dagen', 'value' => 3.3]], $data['groups']);
		$this->assertSame(3.3, $data['metric']['value']);
		$this->assertCount(1, $asked);
		$this->assertSame('afgehandeld', $asked[0][0]['status']);
		$this->assertSame(['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days'], $asked[0][1]);
	}//end testTheAverageHandlingTimeIsTheSectionsSingleMetric()

	public function testASumProductWithoutTheProductReaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('SUMPRODUCT is not available here');
		$this->query([])->data(self::source(), ['type' => 'metric', 'expression' => 'SUMPRODUCT(position, impressions)'], self::period());
	}//end testASumProductWithoutTheProductReaderIsRefused()

	/**
	 * The impressions-weighted mean position: SUMPRODUCT is read with the
	 * section's filter, SUM(impressions) is one aggregation.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function testTheWeightedMeanPositionIsTheSectionsSingleMetric(): void {
		$asked = [];
		$products = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class);
		$products->method('sum')->willReturnCallback(
			static function (ReportSectionSource $source, array $call) use (&$asked): float {
				$asked[] = [$call['filter'], $call['args']['factors']];
				return 260.0;
			}
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->once())->method('runAdhocByRef')->willReturn(['value' => 40]);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics($this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class), $products));

		$section = ['type' => 'metric', 'key' => 'positie', 'expression' => 'SUMPRODUCT(position, impressions) / SUM(impressions)', 'filters' => ['query' => 'nextcloud']];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame(6.5, $data['metric']['value']);
		$this->assertCount(1, $asked);
		$this->assertSame('nextcloud', $asked[0][0]['query']);
		$this->assertSame(['position', 'impressions'], $asked[0][1]);
	}//end testTheWeightedMeanPositionIsTheSectionsSingleMetric()

	/**
	 * SUMEXPR hands the parsed expression, the period filter and the period itself to its reader.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function testASumExpressionIsSummedOverThePeriodWithThePeriodItself(): void {
		$asked = [];
		$sums = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum::class);
		$sums->method('sum')->willReturnCallback(
			static function (ReportSectionSource $source, array $call) use (&$asked): float {
				$asked[] = [$call['args']['expression']->fields(), $call['period']];
				return 4750.8;
			}
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class),
			expressions: $sums
		);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), $objects);

		$section = ['type' => 'metric', 'key' => 'woonwerk', 'expression' => 'SUMEXPR(distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60)'];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame(4750.8, $data['metric']['value']);
		$this->assertSame(['distanceKmOneWay', 'daysPerWeek', 'startDate', 'endDate'], $asked[0][0]);
		$this->assertSame(self::period()->from, $asked[0][1]->from);
	}//end testASumExpressionIsSummedOverThePeriodWithThePeriodItself()

	/**
	 * A grouped section with the metric sumexpr is answered by the per-object reader, not the runner.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function testAGroupedSumExpressionSectionIsAnsweredPerObject(): void {
		$sums = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum::class);
		$sums->expects($this->once())->method('grouped')->willReturnCallback(
			static fn (ReportSectionSource $source, array $call): array => ['groups' => [['key' => implode(',', $call['groupBy']), 'value' => 12.5]]]
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class),
			expressions: $sums
		);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), $objects);

		$section = ['type' => 'grouped', 'key' => 'km', 'metric' => 'sumexpr', 'expression' => 'a * 2', 'groupBy' => 'transportMode'];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame([['key' => 'transportMode', 'value' => 12.5]], $data['groups']);
	}//end testAGroupedSumExpressionSectionIsAnsweredPerObject()

	/**
	 * Without a per-object reader, a sumexpr section is refused.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function testASumExpressionSectionWithoutAReaderIsRefused(): void {
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)));
		$section = ['type' => 'total', 'key' => 'km', 'metric' => 'sumexpr', 'expression' => 'a'];

		$this->expectException(InvalidArgumentException::class);
		$query->data(self::source($section), $section, self::period());
	}//end testASumExpressionSectionWithoutAReaderIsRefused()

	/**
	 * Without its reader, SUMEXPR is refused rather than answered wrongly.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function testASumExpressionWithoutItsReaderIsRefused(): void {
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class)
		);
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), $objects);
		$section = ['type' => 'metric', 'key' => 'woonwerk', 'expression' => 'SUMEXPR(a * 2)'];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('SUMEXPR is not available here');
		$query->data(self::source($section), $section, self::period());
	}//end testASumExpressionWithoutItsReaderIsRefused()

	/**
	 * An SLA compliance of 85% against green >= 90 and yellow >= 75 shows 85.0 in
	 * yellow, and the thresholds travel with the answer for the frontend.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#scenario-conditional-kpi-with-threshold
	 */
	public function testAnEightyFivePercentSlaIsYellowAndCarriesItsThresholds(): void {
		$section = [
			'type' => 'metric',
			'key' => 'sla',
			'expression' => 'COUNT(*) / 20 * 100',
			'unit' => '%',
			'thresholds' => [['min' => 90, 'level' => 'green'], ['min' => 75, 'level' => 'yellow'], ['level' => 'red']],
		];
		$data = $this->query(['count' => 17])->data(self::source(), $section, self::period());

		$this->assertEquals(85.0, $data['metric']['value']);
		$this->assertSame(1, $data['metric']['decimals']);
		$this->assertSame('%', $data['metric']['unit']);
		$this->assertSame('yellow', $data['metric']['level']);
		$this->assertSame(['green', 'yellow', 'red'], array_column($data['metric']['thresholds'], 'level'));
	}//end testAnEightyFivePercentSlaIsYellowAndCarriesItsThresholds()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testTwoGroupingFieldsGiveACellPerPairAndATotalPerRowAndColumn(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(function (string $registerRef, string $schemaRef, AggregationQuery $query): array {
			$this->sent[] = $query;
			if ($query->getGroupByFields() === ['type', 'month']) {
				return ['groups' => [
					['keys' => ['type' => 'a', 'month' => '2026-01'], 'value' => 2],
					['keys' => ['type' => 'a', 'month' => '2026-02'], 'value' => 1],
					['keys' => ['type' => 'b', 'month' => '2026-01'], 'value' => 4],
				]];
			}
			if ($query->getGroupByFields() === ['type']) {
				return ['groups' => [['key' => 'a', 'value' => 3], ['key' => 'b', 'value' => 4]]];
			}
			return ['groups' => [['key' => '2026-01', 'value' => 6], ['key' => '2026-02', 'value' => 1]]];
		});
		$this->sent = [];
		$sectionQuery = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));

		$data = $sectionQuery->data(self::source(), ['type' => 'grouped', 'groupBy' => 'type', 'columnBy' => 'month', 'rows' => ['c']], self::period());

		$this->assertSame(['c', 'a', 'b'], $data['pivot']['rows']);
		$this->assertSame(['2026-01', '2026-02'], $data['pivot']['columns']);
		$this->assertSame(
			[['row' => 'a', 'column' => '2026-01', 'value' => 2], ['row' => 'a', 'column' => '2026-02', 'value' => 1], ['row' => 'b', 'column' => '2026-01', 'value' => 4]],
			$data['pivot']['cells']
		);
		$this->assertSame([['key' => 'c', 'value' => 0], ['key' => 'a', 'value' => 3], ['key' => 'b', 'value' => 4]], $data['groups']);
		$this->assertSame([['key' => '2026-01', 'value' => 6], ['key' => '2026-02', 'value' => 1]], $data['pivot']['columnTotals']);
		$this->assertSame(expected: ['type', '2026-01', '2026-02', 'Total'], actual: $data['table']['columns']);
		$this->assertSame(expected: [['c', 0, 0, 0], ['a', 2, 1, 3], ['b', 4, 0, 4], ['Total', 6, 1, null]], actual: $data['table']['rows']);
	}//end testTwoGroupingFieldsGiveACellPerPairAndATotalPerRowAndColumn()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function testAGroupedSectionWithoutColumnByHasNoPivot(): void {
		$data = $this->query(['groups' => [['key' => 'a', 'value' => 1]]])->data(self::source(), ['type' => 'grouped', 'groupBy' => 'type'], self::period());

		$this->assertArrayNotHasKey('pivot', $data);
		$this->assertCount(1, $this->sent);
	}//end testAGroupedSectionWithoutColumnByHasNoPivot()
	public function testAStatusHistorySectionWithoutAHistoryReaderIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('A status history section is not available here');

		$this->query([])->data(self::source(['statusHistory' => 'status']), ['type' => 'grouped'], self::period());
	}//end testAStatusHistorySectionWithoutAHistoryReaderIsRefused()

	public function testAGroupedSectionOnARelationPathCountsThroughTheRelationReaderAndKeepsListedRows(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->method('readsPath')->willReturn(true);
		$relations->expects($this->once())->method('groups')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['section']['groupBy'] === 'person.department' && $call['filter'] === ['ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']]))
			->willReturn([['key' => 'Sales', 'value' => 2], ['key' => 'unknown', 'value' => 1]]);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations)));

		$data = $query->data(self::source(), ['type' => 'grouped', 'groupBy' => 'person.department', 'rows' => ['Finance', 'Sales']], self::period());

		$this->assertSame(
			['groups' => [['key' => 'Finance', 'value' => 0], ['key' => 'Sales', 'value' => 2], ['key' => 'unknown', 'value' => 1]]],
			$data
		);
	}//end testAGroupedSectionOnARelationPathCountsThroughTheRelationReaderAndKeepsListedRows()

	public function testANestedObjectPropertyGroupingStaysWithTheAggregationRunner(): void {
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->method('readsPath')->willReturn(false);
		$relations->expects($this->never())->method('groups');
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->once())->method('runAdhocByRef')->willReturn(['groups' => [['key' => 'Utrecht', 'value' => 3]]]);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations)));

		$data = $query->data(self::source(), ['type' => 'grouped', 'groupBy' => 'address.city'], self::period());

		$this->assertSame(['groups' => [['key' => 'Utrecht', 'value' => 3]]], $data);
	}//end testANestedObjectPropertyGroupingStaysWithTheAggregationRunner()

	public function testARelationPathSectionWithColumnByPivotsThroughTheRelationReader(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$pivot = [
			'rows' => ['10'],
			'columns' => ['credit', 'debit'],
			'cells' => [['row' => '10', 'column' => 'debit', 'value' => 5], ['row' => '10', 'column' => 'credit', 'value' => 3]],
			'rowTotals' => [['key' => '10', 'value' => 8]],
			'columnTotals' => [['key' => 'credit', 'value' => 3], ['key' => 'debit', 'value' => 5]],
		];
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->method('readsPath')->willReturn(true);
		$relations->expects($this->never())->method('groups');
		$relations->expects($this->once())->method('pivot')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['section']['columnBy'] === 'side' && $call['filter'] === ['ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']]))
			->willReturn($pivot);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations)));

		$section = ['type' => 'grouped', 'groupBy' => 'accountRef.taskField', 'columnBy' => 'side', 'metric' => 'sum', 'field' => 'amount'];
		$data = $query->data(self::source(), $section, self::period());

		$this->assertSame($pivot['rowTotals'], $data['groups']);
		$this->assertSame($pivot, $data['pivot']);
		$this->assertSame([['10', 3, 5, 8], ['Total', 3, 5, null]], $data['table']['rows'] ?? null);
	}//end testARelationPathSectionWithColumnByPivotsThroughTheRelationReader()

	public function testADottedFieldWithoutTheRelationReaderStaysWithTheAggregationRunner(): void {
		$data = $this->query(['groups' => [['key' => 'Utrecht', 'value' => 3]]])->data(self::source(), ['type' => 'grouped', 'groupBy' => 'address.city'], self::period());

		$this->assertSame(['groups' => [['key' => 'Utrecht', 'value' => 3]]], $data);
	}//end testADottedFieldWithoutTheRelationReaderStaysWithTheAggregationRunner()

	public function testAMetadataGroupingIsNotARelationPath(): void {
		$this->query(['groups' => []])->data(self::source(), ['type' => 'grouped', 'groupBy' => '@self.owner'], self::period());
		$this->assertCount(1, $this->sent);
	}//end testAMetadataGroupingIsNotARelationPath()
	public function testASectionFilteredThroughARelationRoutesToTheRelationReaderWithoutTheRelationKeys(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method($this->anything());
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->once())->method('groups')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['filter'] === ['side' => 'credit'] && $call['rows']->datePath === 'transaction.settledAt'))
			->willReturn([['key' => 'Sales', 'value' => 100]]);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line', 'filters' => ['side' => 'credit', 'transaction.status' => 'settled']], 'dateField' => 'transaction.settledAt'], []);

		$section = ['type' => 'grouped', 'groupBy' => 'person.department', 'metric' => 'sum', 'field' => 'amount'];

		$this->assertSame([['key' => 'Sales', 'value' => 100]], $query->data($source, $section, self::period())['groups']);
	}

	public function testAHistogramFilteredThroughARelationIsRefused(): void {
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class)));
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line', 'filters' => ['transaction.status' => 'settled']]], []);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('supported in a series, a total, a grouped and a metric section');

		$query->data($source, ['type' => 'histogram', 'field' => 'amount', 'buckets' => [0, 10]], self::period());
	}
	public function testASeriesFilteredThroughARelationFillsEveryMonthFromTheRelationReader(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method($this->anything());
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->once())->method('seriesCounts')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['gap'] === 'month' && $call['filter'] === [] && $call['dateField'] === 'transaction.settledAt'))
			->willReturn(['2026-02' => 3]);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line'], 'dateField' => 'transaction.settledAt'], []);

		$groups = $query->data($source, ['type' => 'series', 'interval' => 'month'], self::period())['groups'];

		$this->assertSame([['2026-01', 0], ['2026-02', 3], ['2026-03', 0]], array_map(static fn (array $group): array => [$group['key'], $group['value']], $groups));
	}
	public function testASummedSeriesFilteredThroughARelationLeavesEmptyMonthsAtZeroAndSplitsByColumn(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method($this->anything());
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->never())->method('seriesCounts');
		$relations->expects($this->once())->method('seriesMetric')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['metric'] === 'sum' && $call['field'] === 'amount' && $call['columnBy'] === 'side'))
			->willReturn(['totals' => ['2026-02' => 7], 'cells' => [['row' => '2026-02', 'column' => 'credit', 'value' => 3], ['row' => '2026-02', 'column' => 'debit', 'value' => 4]], 'columns' => ['credit' => 3, 'debit' => 4]]);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line'], 'dateField' => 'transaction.settledAt'], []);

		$data = $query->data($source, ['type' => 'series', 'interval' => 'month', 'metric' => 'sum', 'field' => 'amount', 'columnBy' => 'side'], self::period());

		$this->assertSame([['2026-01', 0], ['2026-02', 7], ['2026-03', 0]], array_map(static fn (array $group): array => [$group['key'], $group['value']], $data['groups']));
		$this->assertSame(['credit', 'debit'], $data['pivot']['columns']);
		$this->assertSame(['credit' => 3, 'debit' => 4], ['credit' => $data['pivot']['columnTotals'][0]['value'], 'debit' => $data['pivot']['columnTotals'][1]['value']]);
	}
	public function testASplitSeriesColumnTotalIsTheAnswersColumnValueNotAnAverageOfItsCells(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->method('seriesMetric')->willReturn(
			[
				'totals' => ['2026-02' => 15, '2026-03' => 20],
				'cells' => [['row' => '2026-02', 'column' => 'Sales', 'value' => 10], ['row' => '2026-03', 'column' => 'Sales', 'value' => 20]],
				'columns' => ['Sales' => 19.0],
			]
		);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line'], 'dateField' => 'transaction.settledAt'], []);

		$data = $query->data($source, ['type' => 'series', 'interval' => 'month', 'metric' => 'avg', 'field' => 'amount', 'columnBy' => 'side'], self::period());

		$this->assertSame([['key' => 'Sales', 'value' => 19.0]], $data['pivot']['columnTotals']);
	}
	/**
	 * An avg, min or max series leaves a month without rows empty (null), where count and sum show 0.
	 *
	 * @return void
	 */
	public function testAnAveragedSeriesLeavesEmptyMonthsEmptyNotZero(): void {
		foreach (['avg', 'min', 'max'] as $metric) {
			$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
			$relations->method('seriesMetric')->willReturn(['totals' => ['2026-02' => 5], 'cells' => [], 'columns' => []]);
			$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
			$query   = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
			$source  = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line'], 'dateField' => 'transaction.settledAt'], []);

			$data = $query->data($source, ['type' => 'series', 'interval' => 'month', 'metric' => $metric, 'field' => 'amount'], self::period());

			$this->assertSame([['2026-01', null], ['2026-02', 5], ['2026-03', null]], array_map(static fn (array $group): array => [$group['key'], $group['value']], $data['groups']), $metric);
		}
	}

	public function testAPivotFilteredThroughARelationRoutesToTheRelationPivot(): void {
		$pivot = ['rows' => ['Sales'], 'columns' => ['credit'], 'cells' => [['row' => 'Sales', 'column' => 'credit', 'value' => 4]], 'rowTotals' => [['key' => 'Sales', 'value' => 4]], 'columnTotals' => [['key' => 'credit', 'value' => 4]]];
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->never())->method('groups');
		$relations->expects($this->once())->method('pivot')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['filter'] === [] && isset($call['rows'], $call['period'])))
			->willReturn($pivot);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line', 'filters' => ['transaction.status' => 'settled']], 'dateField' => 'transaction.settledAt'], []);

		$data = $query->data($source, ['type' => 'grouped', 'groupBy' => 'person.department', 'columnBy' => 'side', 'metric' => 'sum', 'field' => 'amount'], self::period());

		$this->assertSame($pivot['rowTotals'], $data['groups']);
		$this->assertSame($pivot, $data['pivot']);
	}
	public function testATotalFilteredThroughARelationIsTheRelationReadersTotalUnderItsTitle(): void {
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->once())->method('total')->willReturn(140.5);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line', 'filters' => ['transaction.status' => 'settled']]], []);

		$data = $query->data($source, ['type' => 'total', 'title' => 'Settled', 'metric' => 'sum', 'field' => 'amount'], self::period());

		$this->assertSame([['key' => 'Settled', 'value' => 140.5]], $data['groups']);
	}
	public function testAnUngroupedMetricFilteredThroughARelationIsRoundedToItsDecimals(): void {
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->once())->method('metricValue')->willReturn(33.3333);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line', 'filters' => ['transaction.status' => 'settled']]], []);

		$data = $query->data($source, ['type' => 'metric', 'key' => 'margin', 'title' => 'Margin', 'expression' => 'SUM(amount) / COUNT(*)', 'decimals' => 2], self::period());

		$this->assertSame([['key' => 'Margin', 'value' => 33.33]], $data['groups']);
	}
	public function testAGroupedMetricFilteredThroughARelationTakesItsGroupsFromTheRelationReader(): void {
		$relations = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class);
		$relations->expects($this->never())->method('metricValue');
		$relations->expects($this->once())->method('metricGroups')->willReturn([['key' => 'Sales', 'value' => 60.0]]);
		$readers = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders(related: new \OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders(groups: $relations));
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), readers: $readers);
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'line', 'filters' => ['transaction.status' => 'settled']]], []);

		$data = $query->data($source, ['type' => 'metric', 'key' => 'avg', 'groupBy' => 'person.department', 'expression' => 'SUM(amount) / COUNT(*)'], self::period());

		$this->assertSame([['key' => 'Sales', 'value' => 60.0]], $data['groups']);
		$this->assertArrayHasKey('metric', $data);
	}
}//end class
