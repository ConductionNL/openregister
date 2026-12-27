<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

/**
 * ReportSectionScope: the period filter an aggregation narrows, and the rendered sections a metric names.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportSectionScopeTest extends TestCase {

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], []);
	}//end source()

	public function testItKeepsTheSourceAndTheNarrowedFilter(): void {
		$source = self::source();
		$scope = new ReportSectionScope(source: $source, filter: ['status' => 'open']);

		self::assertSame($source, $scope->source);
		self::assertSame(['status' => 'open'], $scope->filter);
		self::assertSame([], $scope->sets);
	}//end testItKeepsTheSourceAndTheNarrowedFilter()

	public function testAnAggregationConditionIsAddedOnTopOfThePeriodFilter(): void {
		$scope = new ReportSectionScope(source: self::source(), filter: ['ingediend' => ['>=' => '2026-01-01'], 'status' => 'open']);

		self::assertSame(
			['ingediend' => ['>=' => '2026-01-01'], 'status' => 'closed', 'type' => 'bezwaar'],
			$scope->filterWith(extra: ['status' => 'closed', 'type' => 'bezwaar'])
		);
		self::assertSame(['ingediend' => ['>=' => '2026-01-01'], 'status' => 'open'], $scope->filter, 'the scope itself is not changed');
	}//end testAnAggregationConditionIsAddedOnTopOfThePeriodFilter()

	public function testARenderedSectionAnswersItsWithinAndGroupsCounts(): void {
		$scope = new ReportSectionScope(source: self::source(), filter: [], sets: ['teams' => ['within' => 4, 'groups' => 7]]);

		self::assertSame(4, $scope->setCount(key: 'teams', metric: 'within'));
		self::assertSame(7, $scope->setCount(key: 'teams', metric: 'groups'));
		self::assertNull($scope->setCount(key: 'unknown', metric: 'within'));
		self::assertNull($scope->setCount(key: 'teams', metric: 'other'));
	}//end testARenderedSectionAnswersItsWithinAndGroupsCounts()

	public function testAnObjectMetricIsAnsweredOverTheScopeSourceAndFilter(): void {
		$source = self::source();
		$dates = ['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'days'];
		$reader = $this->createMock(ReportObjectMetrics::class);
		$reader->expects(self::once())->method('answer')
			->with($source, ['metric' => 'datediff', 'filter' => ['status' => 'open'], 'args' => $dates])
			->willReturn(2.5);

		$scope = new ReportSectionScope(source: $source, filter: ['status' => 'open']);

		self::assertSame(2.5, $scope->objectMetric(reader: $reader, metric: 'datediff', args: $dates));
	}//end testAnObjectMetricIsAnsweredOverTheScopeSourceAndFilter()

	public function testAnObjectMetricWithoutAReaderIsRefusedByName(): void {
		$scope = new ReportSectionScope(source: self::source(), filter: []);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('SUMPRODUCT is not available here');
		$scope->objectMetric(reader: null, metric: 'sumproduct', args: ['factors' => ['a', 'b']]);
	}//end testAnObjectMetricWithoutAReaderIsRefusedByName()
}//end class
