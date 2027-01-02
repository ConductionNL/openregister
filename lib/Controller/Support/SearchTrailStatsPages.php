<?php

/**
 * OpenRegister search trail statistics pages
 *
 * The paged statistics lists of the search-trail analytics: popular terms,
 * register/schema statistics and user agents. Split out of SearchTrailController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

// No strict_types: like SearchTrailController, where this code came from, a numeric string limit
// from the request is coerced to the int ResultWindow takes.

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\SearchTrailServiceInterface;

/**
 * Builds the paged statistics lists of the search-trail analytics.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
 */
final class SearchTrailStatsPages {
	/**
	 * Constructor.
	 *
	 * @param SearchTrailServiceInterface $service     The search trail service.
	 * @param SearchTrailQueryParams      $queryParams The request's period and page links.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SearchTrailServiceInterface $service,
		private readonly SearchTrailQueryParams $queryParams,
	) {
	}//end __construct()

	/**
	 * The paging envelope of a page of results, with its next and previous links.
	 *
	 * @param array        $results The results of the page.
	 * @param ResultWindow $window  The total and the page position of the results.
	 *
	 * @return array<string, mixed> The envelope.
	 *
	 * @phpstan-param array<int, mixed> $results
	 *
	 * @psalm-param array<int, mixed> $results
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function paginate(array $results, ResultWindow $window): array {
		$envelope = $window->over(results: $results);

		return $envelope + $this->queryParams->pageLinks()->around(page: $envelope['page'], pages: $envelope['pages']);
	}//end paginate()

	/**
	 * The paging window of a statistics list: its total with the page size and position of its query.
	 *
	 * @param mixed                $total The total number of entries.
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return ResultWindow The paging window.
	 */
	private function statsWindow(mixed $total, array $query): ResultWindow {
		return new ResultWindow(
			total: $total,
			limit: $query['statsLimit'],
			offset: $query['offset'] ?? 0,
			page: $query['page'] ?? 1
		);
	}//end statsWindow()

	/**
	 * A paged statistics list with the search count and period of the service result.
	 *
	 * @param array<string, mixed> $envelope      The paging envelope.
	 * @param array<string, mixed> $serviceResult The service result; a missing count is 0, a missing period null.
	 *
	 * @return array<string, mixed> The envelope with total_searches and period.
	 */
	private function withSearchMeta(array $envelope, array $serviceResult): array {
		$envelope['total_searches'] = $serviceResult['total_searches'] ?? 0;
		$envelope['period'] = $serviceResult['period'] ?? null;
		return $envelope;
	}//end withSearchMeta()

	/**
	 * The popular search terms, paged, with the search count and period.
	 *
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return array<string, mixed> The paged terms.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function popularTermsPage(array $query): array {
		$serviceResult = $this->service->getPopularSearchTerms(
			period: $this->queryParams->period(),
			limit: (int)$query['statsLimit']
		);

		return $this->withSearchMeta(
			envelope: $this->paginate(
				results: $serviceResult['terms'] ?? [],
				window: $this->statsWindow(total: $serviceResult['total_unique_terms'] ?? 0, query: $query)
			),
			serviceResult: $serviceResult
		);
	}//end popularTermsPage()

	/**
	 * The register/schema statistics, paged, with the search count and period.
	 *
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return array<string, mixed> The paged statistics.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function registerSchemaPage(array $query): array {
		$serviceResult = $this->service->getRegisterSchemaStatistics(from: $query['from'], to: $query['to']);

		return $this->withSearchMeta(
			envelope: $this->paginate(
				results: $serviceResult['statistics'] ?? [],
				window: $this->statsWindow(total: $serviceResult['total_combinations'] ?? 0, query: $query)
			),
			serviceResult: $serviceResult
		);
	}//end registerSchemaPage()

	/**
	 * The user agents, paged; a structured service result also carries its period and browser breakdown.
	 *
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return array<string, mixed> The paged user agents.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function userAgentPage(array $query): array {
		$serviceResult = $this->service->getUserAgentStatistics(
			period: $this->queryParams->period(),
			limit: (int)$query['statsLimit']
		);
		if (($serviceResult['user_agents'] ?? null) !== null) {
			return $this->structuredUserAgentPage(serviceResult: $serviceResult, query: $query);
		}

		// A simple array is the user agents list itself, possibly associative.
		$userAgents = array_values($serviceResult);
		return $this->paginate(results: $userAgents, window: $this->statsWindow(total: count($userAgents), query: $query));
	}//end userAgentPage()

	/**
	 * The user agents of a structured service result (user_agents, browser_distribution, total_user_agents, period).
	 *
	 * @param array<string, mixed> $serviceResult The service result.
	 * @param array<string, mixed> $query         The statistics query.
	 *
	 * @return array<string, mixed> The paged user agents with period and, when known, the browser breakdown.
	 */
	private function structuredUserAgentPage(array $serviceResult, array $query): array {
		$userAgents = [];
		if (is_array($serviceResult['user_agents']) === true) {
			$userAgents = array_values($serviceResult['user_agents']);
		}

		// The service does not return a search count.
		$envelope = $this->withSearchMeta(
			envelope: $this->paginate(
				results: $userAgents,
				window: $this->statsWindow(total: $serviceResult['total_user_agents'] ?? 0, query: $query)
			),
			serviceResult: ['period' => $serviceResult['period'] ?? null]
		);

		return $this->withBrowserBreakdown(envelope: $envelope, browserStats: $serviceResult['browser_distribution'] ?? null);
	}//end structuredUserAgentPage()

	/**
	 * The paged user agents with the browser breakdown, when the service returned a non-empty one.
	 *
	 * @param array<string, mixed> $envelope     The paged user agents.
	 * @param mixed                $browserStats The browser distribution of the service result.
	 *
	 * @return array<string, mixed> The envelope.
	 */
	private function withBrowserBreakdown(array $envelope, mixed $browserStats): array {
		if ($browserStats !== null && empty($browserStats) === false) {
			$envelope['browser_breakdown'] = $browserStats;
		}

		return $envelope;
	}//end withBrowserBreakdown()
}//end class
