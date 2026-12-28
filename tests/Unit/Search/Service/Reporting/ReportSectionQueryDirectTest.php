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
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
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
			static function (ReportSectionSource $source, array $filter, array $dates) use (&$asked): float {
				$asked[] = [$filter, $dates];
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

	/**
	 * A grouped section over `items` is summed by the nested reader over the period-narrowed
	 * filter, not by the aggregation runner, and keeps its listed rows.
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#scenario-items-of-a-list-of-objects
	 */
	public function testAnItemsSectionIsSummedByTheNestedReaderWithItsListedRows(): void {
		$asked = [];
		$nested = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportNestedSums::class);
		$nested->method('groups')->willReturnCallback(
			static function (ReportSectionSource $source, array $call) use (&$asked): array {
				$asked[] = $call['filter'];
				return [['key' => '/a', 'value' => 10], ['key' => '/b', 'value' => 3]];
			}
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class),
			nested: $nested
		);
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), $objects);

		$section = ['type' => 'grouped', 'items' => 'pages', 'groupBy' => 'path', 'metric' => 'sum', 'field' => 'count', 'rows' => ['/home']];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame([['key' => '/home', 'value' => 0], ['key' => '/a', 'value' => 10], ['key' => '/b', 'value' => 3]], $data['groups']);
		$this->assertSame(['ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']], $asked[0]);
	}//end testAnItemsSectionIsSummedByTheNestedReaderWithItsListedRows()

	public function testAnEntriesSectionWithoutPerObjectReadersIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`entries`');

		$section = ['type' => 'grouped', 'entries' => 'devices', 'metric' => 'sum'];
		$this->query(['groups' => []])->data(self::source($section), $section, self::period());
	}//end testAnEntriesSectionWithoutPerObjectReadersIsRefused()

	public function testAnEntriesSectionWithoutANestedReaderIsRefused(): void {
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class)
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), $objects);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not available here');

		$section = ['type' => 'grouped', 'entries' => 'devices', 'metric' => 'sum'];
		$query->data(self::source($section), $section, self::period());
	}//end testAnEntriesSectionWithoutANestedReaderIsRefused()

	/**
	 * The top-N cut and the `other` row apply to the summed rows of a nested section.
	 *
	 * @spec openspec/changes/report-grouped-item-sums/specs/rapportage-bi-export/spec.md#scenario-together-with-top-n
	 */
	public function testTheTopNCutAppliesToTheSummedRows(): void {
		$nested = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportNestedSums::class);
		$nested->method('groups')->willReturn(
			[['key' => 'desktop', 'value' => 15], ['key' => 'mobile', 'value' => 7], ['key' => 'tablet', 'value' => 2], ['key' => 'tv', 'value' => 1]]
		);
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class),
			nested: $nested
		);
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), $objects);

		$section = ['type' => 'grouped', 'entries' => 'devices', 'metric' => 'sum', 'orderBy' => 'value', 'direction' => 'desc', 'limit' => 2, 'other' => 'Other'];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame([['key' => 'desktop', 'value' => 15], ['key' => 'mobile', 'value' => 7], ['key' => 'Other', 'value' => 3, 'other' => true]], $data['groups']);
	}//end testTheTopNCutAppliesToTheSummedRows()

	/**
	 * A section over a status history is answered by the status history reader that the
	 * per-object readers carry, over the period-narrowed filter, and never by the runner.
	 */
	public function testAStatusHistorySectionIsAnsweredThroughThePerObjectReaders(): void {
		$asked = [];
		$history = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportStatusHistory::class);
		$history->method('groups')->willReturnCallback(
			static function (ReportSectionSource $source, array $section, array $filter) use (&$asked): array {
				$asked[] = [$source->statusField, $filter];
				return [['key' => 'open → closed', 'value' => 2]];
			}
		);
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class),
			history: $history
		);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$query = new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)), $objects);

		$section = ['type' => 'grouped', 'statusHistory' => ['field' => 'status']];
		$data = $query->data(self::source($section), $section, self::period());

		$this->assertSame([['key' => 'open → closed', 'value' => 2]], $data['groups']);
		$this->assertSame([['status', ['ingediend' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']]]], $asked);
	}//end testAStatusHistorySectionIsAnsweredThroughThePerObjectReaders()

	public function testAStatusHistorySectionWithoutAStatusHistoryReaderIsRefused(): void {
		$objects = new \OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics(
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class),
			$this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct::class)
		);
		$query = new ReportSectionQuery(new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class)), $objects);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('status history');

		$section = ['type' => 'grouped', 'statusHistory' => ['field' => 'status']];
		$query->data(self::source($section), $section, self::period());
	}//end testAStatusHistorySectionWithoutAStatusHistoryReaderIsRefused()
}//end class
