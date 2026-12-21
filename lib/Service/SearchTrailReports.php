<?php

/**
 * OpenRegister SearchTrailReports
 *
 * The analytics read side of the search trails: statistics, popular terms, activity, register/schema combinations and user agents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;

/**
 * Search trail analytics, each report read from the mapper and shaped with
 * its period.
 *
 * Built by {@see SearchTrailService}.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 */
final class SearchTrailReports {

	/**
	 * Adds rates and period metrics to the raw counts.
	 *
	 * @var SearchTrailStatistics
	 */
	private readonly SearchTrailStatistics $statistics;

	/**
	 * Reads peaks and trends from search activity.
	 *
	 * @var SearchTrailActivityInsights
	 */
	private readonly SearchTrailActivityInsights $activityInsights;

	/**
	 * Adds browser information to user-agent rows.
	 *
	 * @var SearchTrailUserAgentParser
	 */
	private readonly SearchTrailUserAgentParser $userAgentParser;

	/**
	 * Constructor.
	 *
	 * @param SearchTrailMapperInterface $mapper The search trail store.
	 */
	public function __construct(
		private readonly SearchTrailMapperInterface $mapper,
	) {
		$this->statistics = new SearchTrailStatistics();
		$this->activityInsights = new SearchTrailActivityInsights();
		$this->userAgentParser = new SearchTrailUserAgentParser();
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
		$mapper = $this->mapper;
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
		$terms = $this->mapper->getPopularSearchTerms(limit: $limit, from: $period->from, to: $period->to);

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
		$activity = $this->mapper->getSearchActivityByTime(interval: $interval, from: $period->from, to: $period->to);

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
		$stats = $this->mapper->getSearchStatisticsByRegisterSchema(from: $from, to: $to);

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
		$stats = $this->mapper->getUserAgentStatistics(limit: $limit, from: $period->from, to: $period->to);
		$enhancedStats = $this->userAgentParser->withBrowserInfo(stats: $stats);

		return $this->statistics->userAgentReport(userAgentStats: $enhancedStats, period: $period);
	}//end getUserAgentStatistics()
}//end class
