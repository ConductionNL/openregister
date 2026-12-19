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

use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Controller\Support\AuditorOrAdminGate;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Controller\Support\SearchTrailPageLinks;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCA\OpenRegister\Service\SearchPeriod;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCA\OpenRegister\Controller\Support\SearchTrailControllerServices;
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
	 * Request keys that are pagination, search or sort, each in a plain and an underscore-prefixed form.
	 */
	private const PREFIXABLE_KEYS = ['limit', 'offset', 'page', 'search', 'sort', 'order'];

	/**
	 * Request keys that are dates or system fields.
	 */
	private const SYSTEM_KEYS = ['from', 'to', '_route', 'id'];

	/**
	 * Export columns and the getter of the search trail that fills each one.
	 */
	private const EXPORT_COLUMNS = [
		'id' => 'getId',
		'search_term' => 'getSearchTerm',
		'request_uri' => 'getRequestUri',
		'result_count' => 'getResultCount',
		'total_results' => 'getTotalResults',
		'response_time' => 'getResponseTime',
		'execution_type' => 'getExecutionType',
		'user_id' => 'getUser',
		'user_agent' => 'getUserAgent',
		'ip_address' => 'getIpAddress',
		'session_id' => 'getSession',
		'created' => 'getCreated',
	];

	/**
	 * Export columns added when metadata is requested.
	 */
	private const EXPORT_METADATA_COLUMNS = [
		'search_parameters' => 'getQueryParameters',
	];

	/**
	 * Request keys that shape the export file, never a column filter.
	 */
	private const EXPORT_KEYS = ['format', 'includeMetadata'];

	/**
	 * The search trail service
	 *
	 * @var SearchTrailServiceInterface
	 */
	private readonly SearchTrailServiceInterface $searchTrailService;

	/**
	 * Mapper the admin clear-all path deletes through
	 *
	 * @var SearchTrailRowsInterface
	 */
	private readonly SearchTrailRowsInterface $searchTrailMapper;

	/**
	 * Active user session for caller identity
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for admin / role checks
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The auditor group that reads the instance-wide trails besides administrators (#2001).
	 *
	 * @var AuditorGroupInterface|null
	 */
	private readonly ?AuditorGroupInterface $auditorGroup;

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
		$this->searchTrailService = $services->searchTrailService;
		$this->searchTrailMapper = $services->searchTrailMapper;
		$this->userSession = $services->userSession;
		$this->groupManager = $services->groupManager;
		$this->auditorGroup = $services->auditorGroup;
	}//end __construct()

	/**
	 * An error response.
	 *
	 * @param string $message The error message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failure(string $message, int $status = 500): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end failure()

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
		$gate = new AdministratorOnlyGate(userSession: $this->userSession, groupManager: $this->groupManager);

		return $gate->refusal(forbidden: 'Forbidden: this search-trail operation is admin-only');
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
		$gate = new AuditorOrAdminGate(userSession: $this->userSession, groupManager: $this->groupManager, auditors: $this->auditorGroup);

		return $gate->refusal(forbidden: 'Forbidden: this search-trail read is for administrators and the auditor group');
	}//end requireAuditorOrAdmin()

	/**
	 * The response with the data a builder returns, or the error response when it throws.
	 *
	 * @param callable $build   Builds the response data.
	 * @param string   $failure The error message prefix, followed by the exception message.
	 *
	 * @return JSONResponse The response.
	 */
	private function respond(callable $build, string $failure): JSONResponse {
		try {
			return new JSONResponse(data: $build());
		} catch (\Exception $e) {
			return $this->failure(message: $failure . $e->getMessage());
		}
	}//end respond()

	/**
	 * The response with the data a builder returns, 404 when it hits a missing search trail, or the error response.
	 *
	 * @param callable $build   Builds the response data.
	 * @param string   $failure The error message prefix, followed by the exception message.
	 *
	 * @return JSONResponse The response.
	 */
	private function respondOrNotFound(callable $build, string $failure): JSONResponse {
		try {
			return new JSONResponse(data: $build());
		} catch (DoesNotExistException $e) {
			return $this->failure(message: 'Search trail not found', status: 404);
		} catch (\Exception $e) {
			return $this->failure(message: $failure . $e->getMessage());
		}
	}//end respondOrNotFound()

	/**
	 * The response with the data a builder returns, or an unsuccessful error response when it throws.
	 *
	 * @param callable $build   Builds the response data.
	 * @param string   $failure The error message prefix, followed by the exception message.
	 *
	 * @return JSONResponse The response, with `success: false` before the error when the builder throws.
	 */
	private function respondUnsuccessful(callable $build, string $failure): JSONResponse {
		try {
			return new JSONResponse(data: $build());
		} catch (\Exception $e) {
			return new JSONResponse(data: ['success' => false, 'error' => $failure . $e->getMessage()], statusCode: 500);
		}
	}//end respondUnsuccessful()

	/**
	 * Extract pagination, filter, and search parameters from request
	 *
	 * @return array Request parameters including pagination and filters
	 *
	 * @spec exclude Private helper: parses pagination/filter/date params; the search-trail analytics API is owned by
	 *              retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3.
	 */
	private function extractRequestParameters(): array {
		$params = $this->request->getParams();

		return $this->positionParams(params: $params) + [
			'filters' => $this->filterParams(params: $params),
			'sort' => $this->sortParams(params: $params),
			// Prioritize the underscore-prefixed search parameter.
			'search' => $params['_search'] ?? $params['search'] ?? null,
			// An invalid date is ignored.
			'from' => $this->dateParam(params: $params, name: 'from'),
			'to' => $this->dateParam(params: $params, name: 'to'),
		];
	}//end extractRequestParameters()

	/**
	 * The limit, offset and page of the request; a page without an offset sets the offset.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{limit: int, offset: int|null, page: int|null} The position parameters.
	 */
	private function positionParams(array $params): array {
		// The plain name wins over the underscore-prefixed one.
		$limit = $this->intParam(params: $params, name: 'limit') ?? 20;
		$offset = $this->intParam(params: $params, name: 'offset');
		$page = $this->intParam(params: $params, name: 'page');
		if ($page !== null && $offset === null) {
			$offset = ($page - 1) * $limit;
		}

		return ['limit' => $limit, 'offset' => $offset, 'page' => $page];
	}//end positionParams()

	/**
	 * The sort of the request: newest first, plus the requested field (underscore-prefixed forms win).
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The sort, by field.
	 */
	private function sortParams(array $params): array {
		$sort = ['created' => 'DESC'];
		if (($params['_sort'] ?? null) !== null || (($params['sort'] ?? null) !== null) === true) {
			$sortField = $params['_sort'] ?? $params['sort'] ?? 'created';
			$sortOrder = $params['_order'] ?? $params['order'] ?? 'DESC';
			$sort[$sortField] = $sortOrder;
		}

		return $sort;
	}//end sortParams()

	/**
	 * The request parameters that are filters, without pagination, search, sort, date and system fields.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The filter parameters.
	 */
	private function filterParams(array $params): array {
		$reserved = self::SYSTEM_KEYS;
		foreach (self::PREFIXABLE_KEYS as $key) {
			$reserved[] = $key;
			$reserved[] = '_' . $key;
		}

		return array_filter(
			$params,
			static fn ($key): bool => !in_array($key, $reserved),
			ARRAY_FILTER_USE_KEY
		);
	}//end filterParams()

	/**
	 * Read an integer request parameter, preferring the plain name over its underscore-prefixed form.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $name   The parameter name without underscore.
	 *
	 * @return int|null The value, or null when neither form is set.
	 */
	private function intParam(array $params, string $name): ?int {
		if (($params[$name] ?? null) !== null) {
			return (int)$params[$name];
		}

		if (($params['_' . $name] ?? null) !== null) {
			return (int)$params['_' . $name];
		}

		return null;
	}//end intParam()

	/**
	 * Read a date request parameter.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $name   The parameter name.
	 *
	 * @return DateTime|null The date, or null when it is not set or not a valid date.
	 */
	private function dateParam(array $params, string $name): ?DateTime {
		try {
			return $this->optionalDate(value: $params[$name] ?? null);
		} catch (\Exception $e) {
			return null;
		}
	}//end dateParam()

	/**
	 * A date from a request value.
	 *
	 * An empty or whitespace-only value is no date: PHP would read it as "now",
	 * and a cleanup with `before=` would then remove every trail.
	 *
	 * @param mixed $value The request value.
	 *
	 * @return DateTime|null The date, or null when the value is null or blank.
	 *
	 * @throws \Exception When the value is not a valid date.
	 *
	 * @spec openspec/specs/datetime-input-handling/spec.md
	 */
	private function optionalDate(mixed $value): ?DateTime {
		if ($value === null || (is_string($value) === true && trim($value) === '')) {
			return null;
		}

		return new DateTime($value);
	}//end optionalDate()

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
		$envelope = $window->over(results: $results);
		$links = new SearchTrailPageLinks(currentUrl: $this->request->getRequestUri());

		return $envelope + $links->around(page: $envelope['page'], pages: $envelope['pages']);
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

		return $this->respond(build: fn (): array => $this->indexPage(), failure: 'Failed to retrieve search trails: ');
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

		return $this->respondOrNotFound(
			build: fn (): SearchTrail => $this->searchTrailService->getSearchTrail($id),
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
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-dashboard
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
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-dashboard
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

		return $this->respond(
			build: fn (): array => $this->searchTrailService->getSearchStatistics(...$this->period()),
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

		return $this->respond(
			build: fn (): array => $this->popularTermsPage(query: $this->statsQuery(defaultLimit: 10)),
			failure: 'Failed to get popular search terms: '
		);
	}//end popularTerms()

	/**
	 * The popular search terms, paged, with the search count and period.
	 *
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return array<string, mixed> The paged terms.
	 */
	private function popularTermsPage(array $query): array {
		$serviceResult = $this->searchTrailService->getPopularSearchTerms(
			period: new SearchPeriod(from: $query['from'], to: $query['to']),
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

		return $this->respond(build: fn (): array => $this->activityResult(), failure: 'Failed to get search activity: ');
	}//end activity()

	/**
	 * The search activity of the requested period, by the requested interval.
	 *
	 * @return array<string, mixed> The search activity.
	 */
	private function activityResult(): array {
		$period = $this->period();
		$interval = $this->request->getParam(key: 'interval', default: 'day');

		return $this->searchTrailService->getSearchActivity(period: new SearchPeriod(from: $period['from'], to: $period['to']), interval: $interval);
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

		return $this->respond(
			build: fn (): array => $this->registerSchemaPage(query: $this->statsQuery(defaultLimit: 20)),
			failure: 'Failed to get register/schema statistics: '
		);
	}//end registerSchemaStats()

	/**
	 * The register/schema statistics, paged, with the search count and period.
	 *
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return array<string, mixed> The paged statistics.
	 */
	private function registerSchemaPage(array $query): array {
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

		return $this->respond(
			build: fn (): array => $this->userAgentPage(query: $this->statsQuery(defaultLimit: 10)),
			failure: 'Failed to get user agent statistics: '
		);
	}//end userAgentStats()

	/**
	 * The user agents, paged; a structured service result also carries its period and browser breakdown.
	 *
	 * @param array<string, mixed> $query The statistics query.
	 *
	 * @return array<string, mixed> The paged user agents.
	 */
	private function userAgentPage(array $query): array {
		$serviceResult = $this->searchTrailService->getUserAgentStatistics(
			period: new SearchPeriod(from: $query['from'], to: $query['to']),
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
			$beforeDate = $this->optionalDate(value: $this->request->getParam(key: 'before'));
		} catch (\Exception $e) {
			return $this->failure(message: 'Invalid date format for before parameter', status: 400);
		}

		return $this->respond(build: fn (): array => $this->searchTrailService->cleanupSearchTrails($beforeDate), failure: 'Cleanup failed: ');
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

		return $this->respond(build: fn (): array => $this->exportPayload(), failure: 'Export failed: ');
	}//end export()

	/**
	 * The export of the filtered search trails in the requested format (CSV by default).
	 *
	 * @return array<string, mixed> The success flag and the export file.
	 */
	private function exportPayload(): array {
		$params = $this->extractRequestParameters();
		$format = $this->request->getParam(key: 'format', default: 'csv');
		$includeMetadata = $this->request->getParam(key: 'includeMetadata', default: false);
		$includeMetadata = filter_var($includeMetadata, FILTER_VALIDATE_BOOLEAN);

		$searchTrails = $this->searchTrailService->getSearchTrails(config: $this->exportQuery(params: $params));
		$exportData = $this->exportRows(trails: $searchTrails['results'], includeMetadata: $includeMetadata);

		return ['success' => true, 'data' => $this->exportFile(exportData: $exportData, format: $format)];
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

	/**
	 * The export rows of the search trails.
	 *
	 * @param mixed $trails          The search trails.
	 * @param bool  $includeMetadata Whether to add the search parameters and result metadata.
	 *
	 * @return array<int, array<string, mixed>> The export rows.
	 */
	private function exportRows(mixed $trails, bool $includeMetadata): array {
		$columns = self::EXPORT_COLUMNS;
		if ($includeMetadata === true) {
			$columns += self::EXPORT_METADATA_COLUMNS;
		}

		$exportData = [];
		foreach ($trails as $trail) {
			$row = [];
			foreach ($columns as $column => $getter) {
				$row[$column] = self::exportCell(value: $trail->$getter());
			}

			$exportData[] = $row;
		}

		return $exportData;
	}//end exportRows()

	/**
	 * An export cell: a date as ISO 8601, anything else as it is.
	 *
	 * @param mixed $value The value the trail holds.
	 *
	 * @return mixed The cell.
	 */
	private static function exportCell(mixed $value): mixed {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return $value;
	}//end exportCell()

	/**
	 * The export file of the rows: content, filename, content type and size.
	 *
	 * @param array<int, array<string, mixed>> $exportData The export rows.
	 * @param mixed                            $format     The requested format; `json`, otherwise CSV.
	 *
	 * @return array<string, mixed> The export file.
	 */
	private function exportFile(array $exportData, mixed $format): array {
		$export = $this->exportContent(exportData: $exportData, format: $format);

		return [
			'content' => $export['content'],
			'filename' => 'search-trails-' . date('Y-m-d-H-i-s') . '.' . $export['extension'],
			'contentType' => $export['contentType'],
			'size' => strlen($export['content']),
		];
	}//end exportFile()

	/**
	 * The export content in the requested format, with its content type and filename extension.
	 *
	 * The CSV is built for either format, as it always was.
	 *
	 * @param array<int, array<string, mixed>> $exportData The export rows.
	 * @param mixed                            $format     The requested format; `json`, otherwise CSV.
	 *
	 * @return array{content: string|false, contentType: string, extension: string} The export content.
	 */
	private function exportContent(array $exportData, mixed $format): array {
		$csv = $this->arrayToCsv(data: $exportData);
		if ($format === 'json') {
			return ['content' => json_encode($exportData, JSON_PRETTY_PRINT), 'contentType' => 'application/json', 'extension' => 'json'];
		}

		return ['content' => $csv, 'contentType' => 'text/csv', 'extension' => 'csv'];
	}//end exportContent()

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

		return $this->respondOrNotFound(
			build: fn (): array => $this->deletionOutcome(id: $id),
			failure: 'Deletion failed: '
		);
	}//end destroy()

	/**
	 * Delete the search trail.
	 *
	 * @param int $id The search trail ID.
	 *
	 * @return array<string, mixed> The deletion outcome.
	 *
	 * @throws DoesNotExistException When the search trail does not exist.
	 */
	private function deletionOutcome(int $id): array {
		$this->searchTrailMapper->delete($this->searchTrailMapper->find($id));

		return ['success' => true, 'message' => 'Search trail deleted'];
	}//end deletionOutcome()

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

		$ids = $this->request->getParam(key: 'ids', default: null);
		if (is_string($ids) === true && trim($ids) !== '') {
			$ids = array_map('trim', explode(',', $ids));
		}

		if (is_array($ids) === false || $ids === []) {
			return $this->failure(message: 'Name the search trails to delete in ids', status: 400);
		}

		return $this->respond(
			build: fn (): array => $this->multipleDeletionOutcome(ids: $ids),
			failure: 'Mass deletion failed: '
		);
	}//end destroyMultiple()

	/**
	 * Delete each named search trail; one that does not exist counts as failed.
	 *
	 * @param array<mixed> $ids The search trail IDs.
	 *
	 * @return array<string, mixed> The deletion outcome.
	 */
	private function multipleDeletionOutcome(array $ids): array {
		$deleted = 0;
		$failed  = 0;
		foreach ($ids as $id) {
			if (is_numeric($id) === false) {
				$failed++;
				continue;
			}

			try {
				$this->searchTrailMapper->delete($this->searchTrailMapper->find((int)$id));
				$deleted++;
			} catch (DoesNotExistException $e) {
				$failed++;
			}
		}

		$message = sprintf('%d search trail(s) deleted, %d failed', $deleted, $failed);
		return ['success' => true, 'results' => ['deleted' => $deleted, 'failed' => $failed, 'message' => $message], 'message' => $message];
	}//end multipleDeletionOutcome()

	/**
	 * Convert array to CSV format
	 *
	 * @param array $data The data to convert
	 *
	 * @return string The CSV formatted string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SpreadsheetCell is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function arrayToCsv(array $data): string {
		if (empty($data) === true) {
			return '';
		}

		$output = fopen('php://temp', 'r+');
		// Add headers, then the data rows.
		fputcsv($output, SpreadsheetCell::csvRow(row: array_keys($data[0])));
		foreach ($data as $row) {
			fputcsv($output, SpreadsheetCell::csvRow(row: array_map(static fn ($cell) => self::csvCell(cell: $cell), $row)));
		}

		rewind($output);
		$csv = stream_get_contents($output);
		fclose($output);

		if ($csv === false) {
			return '';
		}

		return $csv;
	}//end arrayToCsv()

	/**
	 * A CSV cell, with an array or object flattened to a JSON string.
	 *
	 * Keeps fputcsv from emitting an "Array to string conversion" warning
	 * (and writing the literal "Array") for nested values.
	 *
	 * @param mixed $cell The cell value.
	 *
	 * @return mixed The cell value to write.
	 */
	private static function csvCell(mixed $cell): mixed {
		if (is_array($cell) === true || is_object($cell) === true) {
			return json_encode($cell);
		}

		return $cell;
	}//end csvCell()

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

		return $this->respondUnsuccessful(
			build: fn (): array => $this->clearAllOutcome(cleared: $this->searchTrailMapper->clearAllLogs() === true),
			failure: 'Failed to clear search trails: '
		);
	}//end clearAll()

	/**
	 * The clear-all outcome.
	 *
	 * @param bool $cleared Whether the mapper cleared any search trails.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function clearAllOutcome(bool $cleared): array {
		if ($cleared === true) {
			return [
				'success' => true,
				'message' => 'All search trails cleared successfully',
				'deleted' => 'All expired search trails have been deleted',
			];
		}

		return ['success' => true, 'message' => 'No expired search trails found to clear', 'deleted' => 0];
	}//end clearAllOutcome()
}//end class
