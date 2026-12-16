<?php

/**
 * SearchTrailStatisticsInterface: Aggregate search statistics over a period: totals, popular terms, activity, register/schema and user agents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use DateTime;

/**
 * Aggregate search statistics over a period: totals, popular terms, activity, register/schema and user agents.
 *
 * One role of SearchTrailMapperInterface, which extends every role.
 */
interface SearchTrailStatisticsInterface {

	/**
	 * Get search statistics for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int)[] Array of search statistics
	 *
	 * @psalm-return array{total_searches: int, total_results: int,
	 *     avg_results_per_search: float, avg_response_time: float,
	 *     non_empty_searches: int}
	 */
	public function getSearchStatistics(?DateTime $from = null, ?DateTime $to = null): array;

	/**
	 * Get most popular search terms
	 *
	 * @param int $limit Maximum number of terms to return
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int|mixed)[][] Array of popular search terms with counts
	 *
	 * @psalm-return array<array{term: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	public function getPopularSearchTerms(int $limit = 10, ?DateTime $from = null, ?DateTime $to = null): array;

	/**
	 * Get search activity by time period
	 *
	 * @param string $interval Time interval ('hour', 'day', 'week', 'month')
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int|mixed)[][] Array of search activity by time period
	 *
	 * @psalm-return array<array{period: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	public function getSearchActivityByTime(string $interval = 'day', ?DateTime $from = null, ?DateTime $to = null): array;

	/**
	 * Get search statistics by register and schema
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int|mixed)[][] Array of search statistics by register and schema
	 *
	 * @psalm-return array<array{register: mixed, schema: mixed,
	 *     register_uuid: mixed, schema_uuid: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	public function getSearchStatisticsByRegisterSchema(?DateTime $from = null, ?DateTime $to = null): array;

	/**
	 * Get user agent statistics
	 *
	 * @param int $limit Maximum number of user agents to return
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return (float|int|mixed)[][] Array of user agent statistics
	 *
	 * @psalm-return array<array{user_agent: mixed, count: int,
	 *     avg_results: float, avg_response_time: float}>
	 */
	public function getUserAgentStatistics(int $limit = 10, ?DateTime $from = null, ?DateTime $to = null): array;
}//end interface
