<?php

/**
 * Class SearchTrailController
 *
 * Controller for managing search trail operations and analytics in the OpenRegister app.
 * Provides functionality to retrieve search statistics, popular search terms, and search logs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

namespace OCA\OpenRegister\Controller;

use DateTime;
use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Db\SearchTrail;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Controller\Support\SearchTrailControllerServices;
use OCA\OpenRegister\Controller\Support\SearchTrailQueryParams;
use OCA\OpenRegister\Controller\Support\SearchTrailAdminActions;
use OCA\OpenRegister\Controller\Support\SearchTrailResponder;
use OCA\OpenRegister\Controller\Support\SearchTrailStatsPages;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;

/**
 * Class SearchTrailController
 * Handles all search trail related operations and analytics
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class SearchTrailController extends Controller {
	/**
	 * The search trail service, the mapper the admin clear-all path deletes through, and the gates on
	 * administrators and the auditor group (#2001).
	 *
	 * @var SearchTrailControllerServices
	 */
	private readonly SearchTrailControllerServices $services;

	/**
	 * Reads the pagination, filter, sort, search and date parameters of the request.
	 *
	 * @var SearchTrailQueryParams
	 */
	private readonly SearchTrailQueryParams $queryParams;

	/**
	 * Turns a builder into the endpoint's JSON response.
	 *
	 * @var SearchTrailResponder
	 */
	private readonly SearchTrailResponder $responder;

	/**
	 * Builds the paged statistics lists.
	 *
	 * @var SearchTrailStatsPages
	 */
	private readonly SearchTrailStatsPages $pages;

	/**
	 * Exports and deletes search trails for an administrator.
	 *
	 * @var SearchTrailAdminActions
	 */
	private readonly SearchTrailAdminActions $adminActions;

	/**
	 * Constructor for SearchTrailController
	 *
	 * @param IRequest $request The request object
	 * @param SearchTrailControllerServices $services The services, bundled.
	 */
	public function __construct(
		IRequest $request,
		SearchTrailControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->queryParams = new SearchTrailQueryParams(request: $request);
		$this->responder   = new SearchTrailResponder();
		$this->pages       = new SearchTrailStatsPages(service: $services->searchTrailService, queryParams: $this->queryParams);
		$this->adminActions = new SearchTrailAdminActions(service: $services->searchTrailService, rows: $services->searchTrailMapper);
	}//end __construct()

	/**
	 * Gate sensitive search-trail read operations on admin membership.
	 *
	 * SECURITY: search-trail rows record per-search IP address, user
	 * ID, user-agent and full query string for every search across
	 * every register/schema. Returning them to non-admin callers leaks
	 * PII (GDPR) and gives any authenticated user — including users
	 * restricted to a single app group — a recon view of what every
	 * other tenant is searching for (wave-3 C7). Surface stays
	 * admin-only at both the framework level (no `@NoAdminRequired`)
	 * and the body level (defence-in-depth).
	 *
	 * @return JSONResponse|null 401/403 response when blocked, null when allowed.
	 */
	private function requireAdmin(): ?JSONResponse {
		return $this->services->adminGate()->refusal(forbidden: 'Forbidden: this search-trail operation is admin-only');
	}//end requireAdmin()

	/**
	 * Gate the instance-wide search-trail reads on administrators and the auditor group.
	 *
	 * A privacy officer or security analyst reads these without being made a
	 * server administrator; writing, exporting and deleting stay admin-only
	 * through requireAdmin(). Without an auditor group this admits
	 * administrators only (#2001).
	 *
	 * @return JSONResponse|null 401/403 response when blocked, null when allowed.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	private function requireAuditorOrAdmin(): ?JSONResponse {
		return $this->services->auditorGate()->refusal(forbidden: 'Forbidden: this search-trail read is for administrators and the auditor group');
	}//end requireAuditorOrAdmin()

	/**
	 * Extract pagination, filter, and search parameters from request
	 *
	 * @return array Request parameters including pagination and filters
	 *
	 * @spec exclude Private helper: parses pagination/filter/date params; the search-trail analytics API is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3.
	 */
	private function extractRequestParameters(): array {
		return $this->queryParams->all();
	}//end extractRequestParameters()

	/**
	 * The period of the request, as the from/to arguments of the search-trail service.
	 *
	 * @return array{from: DateTime|null, to: DateTime|null} The period.
	 */
	private function period(): array {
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
	private function paginate(array $results, ResultWindow $window): array {
		return $this->pages->paginate(results: $results, window: $window);
	}//end paginate()

	/**
	 * Get all search trail logs
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * Wave-3 C7.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with search trail logs
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function index(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(build: fn (): array => $this->indexPage(), failure: 'Failed to retrieve search trails: ');
	}//end index()

	/**
	 * The search trails the service pages for the raw request parameters, in the ObjectsController envelope.
	 *
	 * @return array<string, mixed> The paging envelope.
	 */
	private function indexPage(): array {
		// The raw request parameters are what the service expects, without the system parameters.
		$rawParams = $this->request->getParams();
		unset($rawParams['_route'], $rawParams['id']);
		$serviceResult = $this->services->searchTrailService->getSearchTrails($rawParams);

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
	 * Get a specific search trail log by ID
	 *
	 * Open to administrators and the auditor group an administrator names
	 * (#2001): @NoAdminRequired lets the call through to `requireAuditorOrAdmin()`.
	 * Wave-3 C7. IDs
	 * are sequential so without the gate any authed caller could
	 * enumerate every tenant's recorded searches (IP, user ID,
	 * user-agent, query string).
	 *
	 * @param int $id The search trail ID
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with search trail data
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function show(int $id): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respondOrNotFound(
			build: fn (): SearchTrail => $this->services->searchTrailService->getSearchTrail($id),
			failure: 'Failed to retrieve search trail: '
		);
	}//end show()

	/**
	 * The search-trail sidebar's five statistics in one answer.
	 *
	 * The sidebar read the statistics, popular terms, register/schema
	 * statistics, user agents and activity as five requests at once; each paid
	 * Nextcloud's whole per-request cost for a few milliseconds of work and
	 * shared the page's php-fpm workers with its other reads. This answers them
	 * from one request with the same parameters (period, `interval`, `limit`),
	 * each panel carrying the status and body its own endpoint answers, so one
	 * failing panel does not fail the others.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse `{panel: {status, data}}` per panel, or 403 for a non-admin.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function panels(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$answers = [];
		foreach ($this->panelReads() as $panel => $read) {
			$response        = $read();
			$answers[$panel] = ['status' => $response->getStatus(), 'data' => $response->getData()];
		}

		return new JSONResponse(data: $answers);
	}//end panels()

	/**
	 * Each sidebar panel's read, by panel key, through its own endpoint.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	private function panelReads(): array {
		return [
			'statistics'          => fn (): JSONResponse => $this->statistics(),
			'popularTerms'        => fn (): JSONResponse => $this->popularTerms(),
			'registerSchemaStats' => fn (): JSONResponse => $this->registerSchemaStats(),
			'userAgentStats'      => fn (): JSONResponse => $this->userAgentStats(),
			'activity'            => fn (): JSONResponse => $this->activity(),
		];
	}//end panelReads()

	/**
	 * Get search statistics for a given period
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with search statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function statistics(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(
			build: fn (): array => $this->services->searchTrailService->getSearchStatistics(...$this->period()),
			failure: 'Failed to get search statistics: '
		);
	}//end statistics()

	/**
	 * Get popular search terms
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with popular search terms
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function popularTerms(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(
			build: fn (): array => $this->pages->popularTermsPage(query: $this->statsQuery(defaultLimit: 10)),
			failure: 'Failed to get popular search terms: '
		);
	}//end popularTerms()

	/**
	 * Get search activity by time period
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with search activity data
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function activity(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(build: fn (): array => $this->activityResult(), failure: 'Failed to get search activity: ');
	}//end activity()

	/**
	 * The search activity of the requested period, by the requested interval.
	 *
	 * @return array<string, mixed> The search activity.
	 */
	private function activityResult(): array {
		$interval = $this->request->getParam(key: 'interval', default: 'day');

		return $this->services->searchTrailService->getSearchActivity(period: $this->queryParams->period(), interval: $interval);
	}//end activityResult()

	/**
	 * Get search statistics by register and schema
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with register schema statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function registerSchemaStats(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(
			build: fn (): array => $this->pages->registerSchemaPage(query: $this->statsQuery(defaultLimit: 20)),
			failure: 'Failed to get register/schema statistics: '
		);
	}//end registerSchemaStats()

	/**
	 * Get user agent statistics
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with user agent statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function userAgentStats(): JSONResponse {
		$denial = $this->requireAuditorOrAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(
			build: fn (): array => $this->pages->userAgentPage(query: $this->statsQuery(defaultLimit: 10)),
			failure: 'Failed to get user agent statistics: '
		);
	}//end userAgentStats()

	/**
	 * Clean up old search trail logs
	 *
	 * @return JSONResponse JSON response containing cleanup operation results
	 *
	 * @psalm-return JSONResponse<
	 *     200|400|500,
	 *     array{
	 *         error?: string,
	 *         success?: bool,
	 *         deleted?: 0|1,
	 *         message?: 'Cleanup operation failed'|'No expired entries to delete'
	 *             |'Successfully deleted expired search trail entries',
	 *         cleanup_date?: string
	 *     },
	 *     array<never, never>
	 * >
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function cleanup(): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		try {
			$beforeDate = $this->queryParams->optionalDate(value: $this->request->getParam(key: 'before'));
		} catch (\Exception $e) {
			return $this->responder->failure(message: 'Invalid date format for before parameter', status: 400);
		}

		return $this->responder->respond(
			build: fn (): array => $this->services->searchTrailService->cleanupSearchTrails($beforeDate),
			failure: 'Cleanup failed: '
		);
	}//end cleanup()

	/**
	 * Export search trail logs in specified format
	 *
	 * Admin-only at the framework level (no @NoAdminRequired): search-trail
	 * rows carry per-search IP, user id, user-agent and query string across
	 * every register/schema (cross-tenant PII, wave-3 C7), like the sibling
	 * analytics/destructive endpoints. Body `requireAdmin()` is defence-in-depth.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with export data
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function export(): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respond(
			build: fn (): array => $this->adminActions->exportPayload(
				params: $this->extractRequestParameters(),
				format: $this->request->getParam(key: 'format', default: 'csv'),
				includeMetadata: $this->request->getParam(key: 'includeMetadata', default: false)
			),
			failure: 'Export failed: '
		);
	}//end export()

	/**
	 * Delete a single search trail log
	 *
	 * @param int $id The search trail ID to delete
	 *
	 * @return JSONResponse JSON response with deletion result
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function destroy(int $id): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respondOrNotFound(
			build: fn (): array => $this->adminActions->deletionOutcome(id: $id),
			failure: 'Deletion failed: '
		);
	}//end destroy()

	/**
	 * Delete multiple search trail logs based on filters or specific IDs
	 *
	 * @return JSONResponse JSON response with multiple deletion result
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function destroyMultiple(): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$ids = $this->requestedIds();
		if (is_array($ids) === false || $ids === []) {
			return $this->responder->failure(message: 'Name the search trails to delete in ids', status: 400);
		}

		return $this->responder->respond(
			build: fn (): array => $this->adminActions->multipleDeletionOutcome(ids: $ids),
			failure: 'Mass deletion failed: '
		);
	}//end destroyMultiple()

	/**
	 * The request's `ids`: a comma-separated string is split into trimmed ids, anything else is returned as sent.
	 *
	 * @return mixed
	 */
	private function requestedIds(): mixed {
		$ids = $this->request->getParam(key: 'ids', default: null);
		if (is_string($ids) === true && trim($ids) !== '') {
			$ids = array_map('trim', explode(',', $ids));
		}

		return $ids;
	}//end requestedIds()

	/**
	 * Clear all search trail logs
	 *
	 * @return JSONResponse A JSON response indicating success or failure
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function clearAll(): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		return $this->responder->respondUnsuccessful(
			build: fn (): array => $this->adminActions->clearAllOutcome(cleared: $this->services->searchTrailMapper->clearAllLogs() === true),
			failure: 'Failed to clear search trails: '
		);
	}//end clearAll()

}//end class
