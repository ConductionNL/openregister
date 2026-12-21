<?php

/**
 * OpenRegister search trail pages
 *
 * The read side of SearchTrailController: the request parameters, the paged
 * search trail list, the paged statistics lists and the export payload.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\IRequest;

/**
 * Builds the response data of the search trail reads and the export.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
 */
final class SearchTrailPages {
	/**
	 * Request keys that shape the export file, never a column filter.
	 */
	private const EXPORT_KEYS = ['format', 'includeMetadata'];

	/**
	 * Reads the pagination, filter, sort, search and date parameters of the request.
	 *
	 * @var SearchTrailQueryParams
	 */
	private readonly SearchTrailQueryParams $queryParams;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request            The request.
	 * @param SearchTrailServiceInterface $searchTrailService The search trail service.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly SearchTrailServiceInterface $searchTrailService,
	) {
		$this->queryParams = new SearchTrailQueryParams(request: $request);
	}//end __construct()
	/**
	 * Extract pagination, filter, and search parameters from request
	 *
	 * @return array Request parameters including pagination and filters
	 *
	 * @spec exclude Private helper: parses pagination/filter/date params; the search-trail analytics API is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3.
	 */
	public function extractRequestParameters(): array {
		return $this->queryParams->all();
	}//end extractRequestParameters()

	/**
	 * The period of the request, as the from/to arguments of the search-trail service.
	 *
	 * @return array{from: DateTime|null, to: DateTime|null} The period.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function period(): array {
		$params = $this->extractRequestParameters();
		return ['from' => $params['from'], 'to' => $params['to']];
	}//end period()

	/**
	 * The request parameters of a statistics listing, with its page size under `statsLimit`.
	 *
	 * @param int $defaultLimit The page size when the request names none.
	 *
	 * @return array<string, mixed> The request parameters.
	 */
	private function statsQuery(int $defaultLimit): array {
		$query = $this->extractRequestParameters();
		// Prioritize underscore-prefixed limit parameter.
		$query['statsLimit'] = $this->request->getParam('_limit', $this->request->getParam('limit', $defaultLimit));
		return $query;
	}//end statsQuery()

	/**
	 * Private helper method to handle pagination of results.
	 *
	 * This method paginates the given results array based on the provided total, limit, offset, and page parameters.
	 * It calculates the number of pages, sets the appropriate offset and page values, and returns the paginated results
	 * along with metadata such as total items, current page, total pages, limit, and offset.
	 *
	 * @param array        $results The array of objects to paginate.
	 * @param ResultWindow $window  The total and the page position of the results.
	 *
	 * @return (array|float|int|null|string)[]
	 *
	 * @phpstan-param array<int, mixed> $results
	 *
	 * @phpstan-return array<string, mixed>
	 *
	 * @psalm-param array<int, mixed> $results
	 *
	 * @psalm-return array{
	 *     results: array<int, mixed>,
	 *     total: int<0, max>,
	 *     page: float|int<1, max>,
	 *     pages: 1|float,
	 *     limit: int<1, max>,
	 *     offset: int<0, max>,
	 *     next?: null|string,
	 *     prev?: null|string
	 * }
	 *
	 * @spec exclude Private helper: shared pagination-envelope builder; the search-trail analytics API is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3.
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
	 * The search trails the service pages for the raw request parameters, in the ObjectsController envelope.
	 *
	 * @return array<string, mixed> The paging envelope.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function indexPage(): array {
		// The raw request parameters are what the service expects, without the system parameters.
		$rawParams = $this->request->getParams();
		unset($rawParams['_route'], $rawParams['id']);
		$serviceResult = $this->searchTrailService->getSearchTrails($rawParams);

		return $this->paginate(
			results: $serviceResult['results'] ?? [],
			window: new ResultWindow(
				total: $serviceResult['total'] ?? 0,
				limit: $serviceResult['limit'] ?? 20,
				offset: $serviceResult['offset'] ?? 0,
				page: (int)($serviceResult['page'] ?? 1)
			)
		);
	}//end indexPage()

	/**
	 * The popular search terms, paged, with the search count and period.
	 *
	 * @return array<string, mixed> The paged terms.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function popularTermsPage(): array {
		$query = $this->statsQuery(defaultLimit: 10);
		$serviceResult = $this->searchTrailService->getPopularSearchTerms(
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
	 * The search activity of the requested period, by the requested interval.
	 *
	 * @return array<string, mixed> The search activity.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function activityResult(): array {
		$interval = $this->request->getParam(key: 'interval', default: 'day');

		return $this->searchTrailService->getSearchActivity(period: $this->queryParams->period(), interval: $interval);
	}//end activityResult()

	/**
	 * The register/schema statistics, paged, with the search count and period.
	 *
	 * @return array<string, mixed> The paged statistics.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function registerSchemaPage(): array {
		$query = $this->statsQuery(defaultLimit: 20);
		$serviceResult = $this->searchTrailService->getRegisterSchemaStatistics(from: $query['from'], to: $query['to']);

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
	 * @return array<string, mixed> The paged user agents.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function userAgentPage(): array {
		$query = $this->statsQuery(defaultLimit: 10);
		$serviceResult = $this->searchTrailService->getUserAgentStatistics(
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

	/**
	 * The export of the filtered search trails in the requested format (CSV by default).
	 *
	 * @return array<string, mixed> The success flag and the export file.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function exportPayload(): array {
		$params = $this->extractRequestParameters();
		$format = $this->request->getParam(key: 'format', default: 'csv');
		$includeMetadata = $this->request->getParam(key: 'includeMetadata', default: false);
		$includeMetadata = filter_var($includeMetadata, FILTER_VALIDATE_BOOLEAN);

		$searchTrails = $this->searchTrailService->getSearchTrails(config: $this->exportQuery(params: $params));
		$file       = new SearchTrailExportFile();
		$exportData = $file->rows(trails: $searchTrails['results'], includeMetadata: $includeMetadata);

		return ['success' => true, 'data' => $file->of(exportData: $exportData, format: $format)];
	}//end exportPayload()

	/**
	 * The search-trail query of an export: the filters, search and period of the request, unpaged.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The service configuration.
	 */
	private function exportQuery(array $params): array {
		return [
			'filters' => array_diff_key($params['filters'], array_flip(self::EXPORT_KEYS)),
			'search' => $params['search'],
			'from' => $params['from'],
			'to' => $params['to'],
			'limit' => null,
			'offset' => null,
		];
	}//end exportQuery()
}//end class
