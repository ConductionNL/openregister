<?php

/**
 * SearchTrailReports: the search-trail reports combine the mapper's figures with derived rates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the search trail reports.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use OCA\OpenRegister\Db\SearchTrail\CreatedRange;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Service\SearchPeriod;
use OCA\OpenRegister\Service\SearchTrailReports;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Feeds fixed mapper figures and checks each report's derived values and period.
 */
class SearchTrailReportsTest extends TestCase {

	private SearchTrailMapperInterface&MockObject $mapper;

	private SearchTrailReports $reports;

	private DateTime $from;

	private DateTime $to;

	protected function setUp(): void {
		$this->mapper  = $this->createMock(SearchTrailMapperInterface::class);
		$this->reports = new SearchTrailReports(searchTrailMapper: $this->mapper);
		$this->from    = new DateTime('2026-12-01 00:00:00');
		$this->to      = new DateTime('2026-12-10 00:00:00');
	}

	public function testSearchStatisticsAddOutcomeRatesSessionFiguresAndDailyAverages(): void {
		$this->mapper->expects($this->once())->method('getSearchStatistics')
			->with($this->from, $this->to)
			->willReturn(['total_searches' => 200, 'non_empty_searches' => 150, 'total_results' => 1000]);
		$this->mapper->method('getUniqueSearchTermsCount')->willReturn(37);
		$this->mapper->method('getUniqueUsersCount')->willReturn(12);
		$this->mapper->method('getAverageSearchesPerSession')->willReturn(3.5);
		$this->mapper->method('getAverageObjectViewsPerSession')->willReturn(1.25);

		$stats = $this->reports->getSearchStatistics($this->from, $this->to);

		$this->assertSame(150, $stats['searches_with_results']);
		$this->assertSame(50, $stats['searches_without_results']);
		$this->assertSame(75.0, $stats['success_rate']);
		$this->assertSame(37, $stats['unique_search_terms']);
		$this->assertSame(12, $stats['unique_users']);
		$this->assertSame(3.5, $stats['avg_searches_per_session']);
		$this->assertSame(1.25, $stats['avg_object_views_per_session']);
		$this->assertSame(['simple' => 120.0, 'medium' => 60.0, 'complex' => 20.0], $stats['query_complexity']);
		$this->assertSame(['from' => '2026-12-01 00:00:00', 'to' => '2026-12-10 00:00:00', 'days' => 10], $stats['period']);
		$this->assertSame(['searches_per_day' => 20.0, 'results_per_day' => 100.0], $stats['daily_averages']);
	}

	public function testSearchStatisticsWithoutSearchesOrPeriodHaveNoRateOrDailyAverage(): void {
		$this->mapper->method('getSearchStatistics')->willReturn(['total_searches' => 0, 'non_empty_searches' => 0, 'total_results' => 0]);

		$stats = $this->reports->getSearchStatistics();

		$this->assertSame(0, $stats['success_rate']);
		$this->assertSame(['simple' => 0, 'medium' => 0, 'complex' => 0], $stats['query_complexity']);
		$this->assertSame(['from' => null, 'to' => null, 'days' => null], $stats['period']);
		$this->assertArrayNotHasKey('daily_averages', $stats);
	}

	public function testPopularTermsGetTheirShareAndEffectiveness(): void {
		$this->mapper->expects($this->once())->method('getPopularSearchTerms')
			->with(5, $this->callback(fn (CreatedRange $range): bool => ($range->from === $this->from && $range->to === $this->to)))
			->willReturn(
				[
					['term' => 'permit', 'count' => 3, 'avg_results' => 4],
					['term' => 'zzz', 'count' => 1, 'avg_results' => 0],
				]
			);

		$report = $this->reports->getPopularSearchTerms(new SearchPeriod(from: $this->from, to: $this->to), 5);

		$this->assertSame(4, $report['total_searches']);
		$this->assertSame(2, $report['total_unique_terms']);
		$this->assertSame(75.0, $report['terms'][0]['percentage']);
		$this->assertSame('high', $report['terms'][0]['effectiveness']);
		$this->assertSame(25.0, $report['terms'][1]['percentage']);
		$this->assertSame('low', $report['terms'][1]['effectiveness']);
		$this->assertSame(['from' => '2026-12-01 00:00:00', 'to' => '2026-12-10 00:00:00'], $report['period']);
	}

	public function testActivityReportsPeakLowAndARisingTrend(): void {
		$activity = [
			['period' => '2026-12-01', 'count' => 2],
			['period' => '2026-12-02', 'count' => 5],
			['period' => '2026-12-03', 'count' => 9],
		];
		$this->mapper->expects($this->once())->method('getSearchActivityByTime')
			->with('hour', $this->callback(fn (CreatedRange $range): bool => ($range->from === null && $range->to === null)))
			->willReturn($activity);

		$report = $this->reports->getSearchActivity(new SearchPeriod(), 'hour');

		$this->assertSame($activity, $report['activity']);
		$this->assertSame('hour', $report['interval']);
		$this->assertSame('2026-12-03', $report['insights']['peak_period']);
		$this->assertSame(9, $report['insights']['peak_count']);
		$this->assertSame('2026-12-01', $report['insights']['low_period']);
		$this->assertSame('increasing', $report['insights']['trend']);
		$this->assertSame(5.33, $report['insights']['average_searches_per_period']);
		$this->assertSame(['from' => null, 'to' => null], $report['period']);
	}

	public function testActivityWithoutDataSaysSo(): void {
		$this->mapper->method('getSearchActivityByTime')->willReturn([]);

		$report = $this->reports->getSearchActivity();

		$this->assertSame('day', $report['interval']);
		$this->assertSame('no_data', $report['insights']['trend']);
		$this->assertNull($report['insights']['peak_period']);
	}

	public function testRegisterSchemaStatisticsAreRatedAndSortedByShare(): void {
		$this->mapper->method('getSearchStatisticsByRegisterSchema')->willReturn(
			[
				['register' => 1, 'schema' => 1, 'count' => 1, 'avg_results' => 0, 'avg_response_time' => 50],
				['register' => 1, 'schema' => 2, 'count' => 3, 'avg_results' => 12, 'avg_response_time' => 80],
			]
		);

		$report = $this->reports->getRegisterSchemaStatistics($this->from, $this->to);

		$this->assertSame(2, $report['total_combinations']);
		$this->assertSame(4, $report['total_searches']);
		$this->assertSame(2, $report['statistics'][0]['schema']);
		$this->assertSame(75.0, $report['statistics'][0]['percentage']);
		$this->assertSame('excellent', $report['statistics'][0]['performance_rating']);
		$this->assertSame('poor', $report['statistics'][1]['performance_rating']);
		$this->assertSame('2026-12-01 00:00:00', $report['period']['from']);
	}

	public function testUserAgentStatisticsNameTheBrowserAndItsShare(): void {
		$this->mapper->expects($this->once())->method('getUserAgentStatistics')
			->with(3, $this->callback(fn (CreatedRange $range): bool => ($range->from === null && $range->to === null)))
			->willReturn(
				[
					['user_agent' => 'Mozilla/5.0 Firefox/120.0', 'count' => 1],
					['user_agent' => 'Mozilla/5.0 Chrome/119.0.1 Safari/537.36', 'count' => 3],
					['user_agent' => 'curl/8.0', 'count' => 4],
				]
			);

		$report = $this->reports->getUserAgentStatistics(new SearchPeriod(), 3);

		$this->assertSame(3, $report['total_user_agents']);
		$this->assertSame(['browser' => 'Firefox', 'version' => '120.0', 'full_string' => 'Mozilla/5.0 Firefox/120.0'], $report['user_agents'][0]['browser_info']);
		$this->assertSame('Chrome', $report['user_agents'][1]['browser_info']['browser']);
		$this->assertSame(
			[
				['browser' => 'unknown', 'count' => 4, 'percentage' => 50.0],
				['browser' => 'Chrome', 'count' => 3, 'percentage' => 37.5],
				['browser' => 'Firefox', 'count' => 1, 'percentage' => 12.5],
			],
			$report['browser_distribution']
		);
	}
}
