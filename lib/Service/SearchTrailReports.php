<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\OpenRegister\Db\SearchTrail\CreatedRange;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;

/**
 * The search analytics: statistics, popular terms, activity, register and schema combinations and user agents.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */
final class SearchTrailReports {

	/**
	 * Calculates the derived statistics.
	 *
	 * @var SearchTrailStatistics
	 */
	private readonly SearchTrailStatistics $statistics;

	/**
	 * Calculates the activity insights.
	 *
	 * @var SearchTrailActivityInsights
	 */
	private readonly SearchTrailActivityInsights $activityInsights;

	/**
	 * Parses user agent strings.
	 *
	 * @var SearchTrailUserAgentParser
	 */
	private readonly SearchTrailUserAgentParser $userAgentParser;

	/**
	 * @param SearchTrailMapperInterface $searchTrailMapper The trail rows.
	 */
	public function __construct(
		private readonly SearchTrailMapperInterface $searchTrailMapper,
	) {
		$this->statistics       = new SearchTrailStatistics();
		$this->activityInsights = new SearchTrailActivityInsights();
		$this->userAgentParser  = new SearchTrailUserAgentParser();
	}//end __construct()

	/**
	 * Get comprehensive search statistics
	 *
	 * @param DateTime|null $from Start date for statistics
	 * @param DateTime|null $to End date for statistics
	 *
	 * @return array Search statistics data
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function getSearchStatistics(?DateTime $from = null, ?DateTime $to = null): array {
		$mapper = $this->searchTrailMapper;
		$stats = $this->statistics->withOutcomeRates(stats: $mapper->getSearchStatistics(from: $from, to: $to));
		$stats['unique_search_terms'] = $mapper->getUniqueSearchTermsCount(from: $from, to: $to);
		$stats['unique_users'] = $mapper->getUniqueUsersCount(from: $from, to: $to);
		$stats['avg_searches_per_session'] = $mapper->getAverageSearchesPerSession(from: $from, to: $to);
		$stats['avg_object_views_per_session'] = $mapper->getAverageObjectViewsPerSession(from: $from, to: $to);

		return $this->statistics->withPeriodMetrics(stats: $stats, period: new SearchPeriod(from: $from, to: $to));
	}//end getSearchStatistics()

	/**
	 * Popular search terms within a date range.
	 *
	 * @param SearchPeriod $period The date range; either end may be open.
	 * @param int          $limit Maximum number of terms to return
	 *
	 * @return array Popular search terms data
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function getPopularSearchTerms(SearchPeriod $period=new SearchPeriod(), int $limit=10): array {
		$terms = $this->searchTrailMapper->getPopularSearchTerms(limit: $limit, range: new CreatedRange(from: $period->from, to: $period->to));

		return $this->statistics->termsReport(terms: $terms, period: $period);
	}//end getPopularSearchTerms()

	/**
	 * Search activity over time within a date range.
	 *
	 * @param SearchPeriod $period The date range; either end may be open.
	 * @param string       $interval Time interval ('hour', 'day', 'week', 'month')
	 *
	 * @return array Search activity data with insights
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function getSearchActivity(SearchPeriod $period=new SearchPeriod(), string $interval='day'): array {
		$activity = $this->searchTrailMapper->getSearchActivityByTime(interval: $interval, range: new CreatedRange(from: $period->from, to: $period->to));

		return [
			'activity' => $activity,
			'insights' => $this->activityInsights->insights(activity: $activity),
			'interval' => $interval,
			'period' => $this->statistics->period(from: $period->from, to: $period->to),
		];
	}//end getSearchActivity()

	/**
	 * Get search statistics by register and schema with insights
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return array Register/schema statistics data
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function getRegisterSchemaStatistics(?DateTime $from = null, ?DateTime $to = null): array {
		$stats = $this->searchTrailMapper->getSearchStatisticsByRegisterSchema(from: $from, to: $to);

		return $this->statistics->combinationsReport(stats: $stats, period: new SearchPeriod(from: $from, to: $to));
	}//end getRegisterSchemaStatistics()

	/**
	 * User agent statistics within a date range.
	 *
	 * @param SearchPeriod $period The date range; either end may be open.
	 * @param int          $limit Maximum number of user agents to return
	 *
	 * @return array User agent statistics data
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function getUserAgentStatistics(SearchPeriod $period=new SearchPeriod(), int $limit=10): array {
		$stats = $this->searchTrailMapper->getUserAgentStatistics(limit: $limit, range: new CreatedRange(from: $period->from, to: $period->to));
		$enhancedStats = $this->userAgentParser->withBrowserInfo(stats: $stats);

		return $this->statistics->userAgentReport(userAgentStats: $enhancedStats, period: $period);
	}//end getUserAgentStatistics()
}//end class
