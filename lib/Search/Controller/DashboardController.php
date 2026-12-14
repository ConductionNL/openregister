<?php

/**
 * OpenConnector Dashboard Controller
 *
 * This file contains the controller for handling dashboard related operations
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

namespace OCA\OpenRegister\Search\Controller;

use DateTime;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Service\ActivityWindow;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCA\OpenRegister\Search\Controller\Support\DashboardControllerServices;
use OCA\OpenRegister\Search\Controller\Support\DashboardPanelRequest;
use OCA\OpenRegister\Search\Controller\Support\DashboardQuery;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

/**
 * DashboardController handles dashboard related operations
 *
 * Controller for handling dashboard related operations in the application.
 * Provides functionality to display the dashboard page and retrieve dashboard data
 * including registers, schemas, and statistics.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-5
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-6
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-7
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
 *
 * @psalm-suppress UnusedClass
 */
class DashboardController extends Controller {

	/**
	 * The dashboard service instance
	 *
	 * Handles business logic for dashboard data retrieval and aggregation.
	 *
	 * @var DashboardService Dashboard service instance
	 */
	private readonly DashboardService $dashboardService;

	/**
	 * Session user, group manager (admin checks) and logger.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * The controller's collaborators, kept for the shell reads the page carries.
	 *
	 * @var DashboardControllerServices
	 */
	private readonly DashboardControllerServices $services;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The current request.
	 * @param DashboardControllerServices $services The dashboard API services.
	 */
	public function __construct(IRequest $request, DashboardControllerServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->dashboardService = $services->dashboardService;
		$this->session          = $services->session;
		$this->services         = $services;
	}//end __construct()

	/**
	 * Check whether the currently authenticated user is a Nextcloud administrator.
	 *
	 * The dashboard analytics aggregate object counts, storage sizes and audit
	 * activity across ALL registers/schemas (tenant-wide, no per-register
	 * scoping). Returning them to a non-admin leaks cross-tenant data, so these
	 * endpoints are admin-only — consistent with the SearchTrail/AuditTrail
	 * analytics posture.
	 *
	 * @return bool True if a user is signed in and belongs to the admin group.
	 */
	private function isCurrentUserAdmin(): bool {
		return $this->session->isAdmin();
	}//end isCurrentUserAdmin()

	/**
	 * Returns the template of the dashboard page
	 *
	 * Renders the dashboard page template with Content Security Policy configured
	 * to allow API connections. Returns error template if rendering fails.
	 *
	 * @return TemplateResponse The rendered template response (or error template on failure)
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return TemplateResponse<200|500, array<string, mixed>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-5
	 */
	public function page(): TemplateResponse {
		try {
			return $this->dashboardTemplate();
		} catch (\Exception $e) {
			// Core's error page with a real 500: the app ships no 'error' template, and '500' was never a layout.
			return new TemplateResponse(
				appName: 'core',
				templateName: 'error',
				params: ['errors' => [['error' => $e->getMessage(), 'hint' => '']]],
				renderAs: TemplateResponse::RENDER_AS_ERROR,
				status: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end page()

	/**
	 * The dashboard page template, allowed to call the API from the browser.
	 *
	 * @return TemplateResponse
	 */
	private function dashboardTemplate(): TemplateResponse {
		// Create template response for dashboard page.
		$response = new TemplateResponse(
			appName: $this->appName,
			templateName: 'index',
			params: []
		);

		// The shell's setup and walkthrough reads ride along with the page.
		$this->services->bootReads?->provide();

		// Return successful template response.
		return $response;
	}//end dashboardTemplate()

	/**
	 * Serve the SPA for deep links (Vue history mode). Delegates to {@see page()}.
	 *
	 * THIS IS THE FIX FOR #133. This app registered exactly one frontend route —
	 * `dashboard#page` at `/` — and nothing that served the SPA shell for a deep
	 * sub-path like /registers or /schemas. A bookmark or full-page load to one
	 * of those therefore never reached the SPA, the router resolved the base
	 * path instead, and the grouped index pages rendered empty (no Add button,
	 * no list). The app was moved back to hash routing to work around it; with
	 * this route the workaround is no longer needed.
	 *
	 * ⚠️ Probing an enumerated path does NOT prove a catch-all exists — probe a
	 * nonsense one. /apps/openregister/zzz-nonsense returned 404 before this and
	 * 401 after.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return TemplateResponse
	 *
	 * @spec exclude Vue history-mode fallback — delegates to page(); pure framework plumbing, no domain logic.
	 */
	public function catchAll(): TemplateResponse {
		return $this->page();
	}//end catchAll()

	/**
	 * Retrieves dashboard data including registers with their schemas
	 *
	 * Returns JSON response containing dashboard data with registers and schemas.
	 * Supports optional filtering by registerId and schemaId query parameters.
	 * Removes pagination and routing parameters before processing.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The JSON response containing registers with schemas
	 *
	 * @psalm-return JSONResponse<
	 *     200|403|500,
	 *     array{
	 *         error?: string,
	 *         registers?: list<array{
	 *             id: 'orphaned'|'totals'|int,
	 *             uuid?: null|string,
	 *             slug?: null|string,
	 *             title: null|string,
	 *             version?: null|string,
	 *             description: null|string,
	 *             schemas: list<array{
	 *                 id: int,
	 *                 uuid: null|string,
	 *                 slug: null|string,
	 *                 title: null|string,
	 *                 version: null|string,
	 *                 description: null|string,
	 *                 summary: null|string,
	 *                 icon: null|string,
	 *                 source: null|string,
	 *                 uri: null|string,
	 *                 properties: array,
	 *                 required: array,
	 *                 allOf: array|null,
	 *                 anyOf: array|null,
	 *                 oneOf: array|null,
	 *                 archive: array|null,
	 *                 authorization: array|null,
	 *                 configuration: array|null|string,
	 *                 groups: array<string, list<string>>|null,
	 *                 hardValidation: bool,
	 *                 immutable: bool,
	 *                 maxDepth: int,
	 *                 searchable: bool,
	 *                 application: null|string,
	 *                 organisation: null|string,
	 *                 owner: null|string,
	 *                 created: null|string,
	 *                 updated: null|string,
	 *                 deleted: null|string,
	 *                 published: null|string,
	 *                 depublished: null|string,
	 *                 stats: array{
	 *                     objects: array{
	 *                         total: int,
	 *                         size: int,
	 *                         invalid: int,
	 *                         deleted: int,
	 *                         locked: int,
	 *                         published: int
	 *                     },
	 *                     logs: array{total: int, size: int},
	 *                     files: array{total: int, size: int},
	 *                     webhookLogs: array{total: int, size: int}
	 *                 }
	 *             }>,
	 *             source?: null|string,
	 *             tablePrefix?: null|string,
	 *             folder?: null|string,
	 *             updated?: null|string,
	 *             created?: null|string,
	 *             owner?: null|string,
	 *             application?: null|string,
	 *             organisation?: null|string,
	 *             authorization?: array|null,
	 *             groups?: array<string, list<string>>,
	 *             configuration?: array|null,
	 *             quota?: array{
	 *                 storage: null,
	 *                 bandwidth: null,
	 *                 requests: null,
	 *                 users: null,
	 *                 groups: null
	 *             },
	 *             usage?: array{
	 *                 storage: 0,
	 *                 bandwidth: 0,
	 *                 requests: 0,
	 *                 users: 0,
	 *                 groups: int<0, max>
	 *             },
	 *             deleted?: null|string,
	 *             published?: null|string,
	 *             depublished?: null|string,
	 *             stats: array{
	 *                 objects: array{
	 *                     total: int,
	 *                     size: int,
	 *                     invalid: int,
	 *                     deleted: int,
	 *                     locked: int,
	 *                     published: int
	 *                 },
	 *                 logs: array{total: int|mixed, size: int|mixed},
	 *                 files: array{total: int, size: int},
	 *                 webhookLogs?: array{total: int, size: int}
	 *             }
	 *         }>
	 *     },
	 *     array<never, never>
	 * >
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-6
	 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-1.2
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			return new JSONResponse(data: ['registers' => $this->dashboardRegisters(params: $this->request->getParams())]);
		} catch (\Exception $e) {
			// Return error response if dashboard data retrieval fails.
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end index()

	/**
	 * The register entries of the dashboard read, for the request's query parameters.
	 *
	 * Only `registerId`, `schemaId`, `_totals` and `_schemas` are read; pagination
	 * and routing parameters are the controller's, never the service's.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<int|string, mixed> The register entries.
	 */
	private function dashboardRegisters(array $params): array {
		$registerId = $params['registerId'] ?? null;
		$schemaId   = $params['schemaId'] ?? null;

		// `_totals=1`: only the System Totals and Orphaned Items entries,
		// for views that show the totals and not every register's entry.
		if (self::isTotalsOnly(value: (string) ($params['_totals'] ?? '')) === true) {
			return $this->dashboardService->getDashboardTotals(registerId: $registerId, schemaId: $schemaId);
		}

		// `_schemas=stats`: each schema as its id and statistics only; the
		// caller joins them with the schema list it reads anyway.
		$statsOnly = self::isSchemaStatsOnly(value: (string) ($params['_schemas'] ?? ''));
		return $this->dashboardService->getRegistersWithSchemas(registerId: $registerId, schemaId: $schemaId, schemaStatsOnly: $statsOnly);
	}//end dashboardRegisters()

	/**
	 * Whether the `_totals` query parameter asks for the totals entries only.
	 *
	 * @param string $value The parameter as the request carries it.
	 *
	 * @return bool True for 1, true, yes or on (any case).
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-1.2
	 */
	public static function isTotalsOnly(string $value): bool {
		return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
	}//end isTotalsOnly()

	/**
	 * Whether the `_schemas` query parameter asks for schema ids and statistics only.
	 *
	 * @param string $value The parameter as the request carries it.
	 *
	 * @return bool True for `stats` (any case).
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
	 */
	public static function isSchemaStatsOnly(string $value): bool {
		return strtolower(trim($value)) === 'stats';
	}//end isSchemaStatsOnly()

	/**
	 * Calculate sizes for objects and logs
	 *
	 * Calculates storage sizes and statistics for objects and logs.
	 * Supports optional filtering by registerId and schemaId to calculate
	 * sizes for specific subsets of data.
	 *
	 * @param int|null $registerId Optional register ID to filter calculations by
	 * @param int|null $schemaId Optional schema ID to filter calculations by
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with calculation results
	 *
	 * @psalm-return JSONResponse<200|403|404|500,
	 *     array{error: string}|array{status: 'error'|'success', message?: string, timestamp: string,
	 *     scope?: array{register: array{id: int, title: null|string}|null,
	 *     schema: array{id: int, title: null|string}|null},
	 *     results?: array{objects: array, logs: array,
	 *     total: array{processed: mixed, failed: mixed}},
	 *     summary?: array{total_processed: mixed, total_failed: mixed,
	 *     success_rate: float}}, array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-7
	 */
	public function calculate(?int $registerId = null, ?int $schemaId = null): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			// Calculate sizes and statistics using dashboard service.
			// Service handles aggregation of object and log sizes.
			$result = $this->dashboardService->sizes()->calculate(registerId: $registerId, schemaId: $schemaId);

			// Return successful response with calculation results.
			return new JSONResponse(data: $result);
		} catch (\Exception $e) {
			$missing = self::missingEntity(error: $e);
			if ($missing !== null) {
				return new JSONResponse(data: ['error' => $missing], statusCode: Http::STATUS_NOT_FOUND);
			}

			return self::calculationFailure(error: $e);
		}
	}//end calculate()

	/**
	 * Which named register or schema a failed calculation could not find, if that was the cause.
	 *
	 * An unknown id is the caller's mistake, not a server failure: it answers 404 like every other
	 * read of a register or schema that does not exist.
	 *
	 * @param \Exception $error The failure.
	 *
	 * @return string|null 'Register not found' or 'Schema not found', or null for any other failure.
	 */
	private static function missingEntity(\Exception $error): ?string {
		$wrapper = null;
		for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof DoesNotExistException) {
				if ($wrapper !== null && str_starts_with($wrapper->getMessage(), 'Register not found') === true) {
					return 'Register not found';
				}

				return 'Schema not found';
			}

			$wrapper = $cause;
		}

		return null;
	}//end missingEntity()

	/**
	 * The 500 answer of a failed size calculation, with a timestamp for debugging.
	 *
	 * @param \Exception $error The failure.
	 *
	 * @return JSONResponse
	 *
	 * @psalm-return JSONResponse<500, array{status: 'error', message: string, timestamp: string}, array<never, never>>
	 */
	private static function calculationFailure(\Exception $error): JSONResponse {
		return new JSONResponse(
			data: [
				'status' => 'error',
				'message' => $error->getMessage(),
				'timestamp' => (new DateTime('now'))->format('c'),
			],
			statusCode: 500
		);
	}//end calculationFailure()

	/**
	 * Get chart data for audit trail actions
	 *
	 * Query parameters (read by {@see DashboardQuery}): `from` and `till`, the start
	 * and end date (Y-m-d), and the optional `registerId` and `schemaId`.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with chart data or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string, labels?: list<array-key>,
	 *     series?: list<array{data: list<int>, name: string}>},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getAuditTrailActionChart(): JSONResponse {
		return $this->auditActionChart(request: $this->query()->panelRequest());
	}//end getAuditTrailActionChart()

	/**
	 * The audit trail action chart of a scope and date range, for an administrator.
	 *
	 * @param DashboardPanelRequest $request The scope (of its window) and the date range.
	 *
	 * @return JSONResponse The chart, 403 for anyone else, or 500 with the message (an unreadable date included).
	 */
	private function auditActionChart(DashboardPanelRequest $request): JSONResponse {
		return $this->adminRead(
			read: fn (): array => $this->dashboardService->auditReads()->getAuditTrailActionChartData(
				period: $request->window->scope->during(
					from: self::dateOrNull(value: $request->from),
					till: self::dateOrNull(value: $request->till)
				)
			)
		);
	}//end auditActionChart()

	/**
	 * Get chart data for objects by register
	 *
	 * @param int|null $registerId Optional register ID
	 * @param int|null $schemaId Optional schema ID
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with chart data or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string, labels?: array<'Unknown'|mixed>, series?: array<int>},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getObjectsByRegisterChart(?int $registerId = null, ?int $schemaId = null): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			$data = $this->dashboardService->getObjectsByRegisterChartData(registerId: $registerId, schemaId: $schemaId);
			return new JSONResponse(data: $data);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end getObjectsByRegisterChart()

	/**
	 * Get chart data for objects by schema
	 *
	 * @param int|null $registerId Optional register ID
	 * @param int|null $schemaId Optional schema ID
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with chart data or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string, labels?: array<'Unknown'|mixed>, series?: array<int>},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getObjectsBySchemaChart(?int $registerId = null, ?int $schemaId = null): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			$data = $this->dashboardService->getObjectsBySchemaChartData(registerId: $registerId, schemaId: $schemaId);
			return new JSONResponse(data: $data);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end getObjectsBySchemaChart()

	/**
	 * Get chart data for objects by size distribution
	 *
	 * @param int|null $registerId Optional register ID
	 * @param int|null $schemaId Optional schema ID
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with chart data or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string,
	 *     labels?: list<'0-1 KB'|'1-10 KB'|'10-100 KB'|'100 KB-1 MB'|'> 1 MB'>,
	 *     series?: list<int>},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getObjectsBySizeChart(?int $registerId = null, ?int $schemaId = null): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			$data = $this->dashboardService->getObjectsBySizeChartData(registerId: $registerId, schemaId: $schemaId);
			return new JSONResponse(data: $data);
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end getObjectsBySizeChart()

	/**
	 * Get audit trail statistics for the dashboard sidebar
	 *
	 * Query parameters (read by {@see DashboardQuery}): the optional `registerId` and
	 * `schemaId` to filter by, and `hours` to look back for recent activity (default: 24).
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with statistics or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string, total?: int, creates?: int,
	 *     updates?: int, deletes?: int, reads?: int},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getAuditTrailStatistics(): JSONResponse {
		$query = $this->query();

		return $this->auditStatistics(scope: $query->scope(), hours: $query->hours());
	}//end getAuditTrailStatistics()

	/**
	 * The audit trail statistics of a scope, for an administrator.
	 *
	 * @param DashboardScope $scope The register/schema scope.
	 * @param int|null       $hours The look-back hours for recent activity.
	 *
	 * @return JSONResponse The statistics, 403 for anyone else, or 500 with the logged failure.
	 */
	private function auditStatistics(DashboardScope $scope, ?int $hours): JSONResponse {
		return $this->adminRead(
			read: fn (): array => $this->dashboardService->auditReads()->getAuditTrailStatistics(scope: $scope, hours: $hours)
		);
	}//end auditStatistics()

	/**
	 * Get action distribution data for audit trails
	 *
	 * Query parameters (read by {@see DashboardQuery}): the optional `registerId` and
	 * `schemaId` to filter by, and `hours` to look back (default: 24).
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with action distribution or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string, actions?: list<array{count: int, name: mixed}>},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getAuditTrailActionDistribution(): JSONResponse {
		$query = $this->query();

		return $this->auditDistribution(scope: $query->scope(), hours: $query->hours());
	}//end getAuditTrailActionDistribution()

	/**
	 * The audit action distribution of a scope, for an administrator.
	 *
	 * @param DashboardScope $scope The register/schema scope.
	 * @param int|null       $hours The look-back hours.
	 *
	 * @return JSONResponse The distribution, 403 for anyone else, or 500 with the logged failure.
	 */
	private function auditDistribution(DashboardScope $scope, ?int $hours): JSONResponse {
		return $this->adminRead(
			read: fn (): array => $this->dashboardService->auditReads()->getAuditTrailActionDistribution(scope: $scope, hours: $hours)
		);
	}//end auditDistribution()

	/**
	 * Get most active objects based on audit trail activity
	 *
	 * Query parameters (read by {@see DashboardQuery}): the optional `registerId` and
	 * `schemaId` to filter by, `limit` (default: 10) and `hours` to look back (default: 24).
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with most active objects or error
	 *
	 * @psalm-return JSONResponse<200|403|500,
	 *     array{error?: string, objects?: list<array{count: int, id: mixed, name: string}>},
	 *     array<never, never>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-graphql-rt-dash/tasks.md#task-8
	 */
	public function getMostActiveObjects(): JSONResponse {
		return $this->mostActive(window: $this->query()->window());
	}//end getMostActiveObjects()
	/**
	 * Every chart and statistics panel of the dashboard in one answer.
	 *
	 * The dashboard used to send seven reads at once (four charts, three
	 * statistics). Each paid Nextcloud's whole per-request cost (~70 ms on the
	 * reference stack) for a few milliseconds of work, and on a full page load
	 * they queued behind each other in php-fpm. This answers them from one
	 * request with the same parameters and the same per-panel results: each
	 * panel carries the status and body its own endpoint answers, so one
	 * failing panel does not fail the others.
	 *
	 * Query parameters (read by {@see DashboardQuery}): `from` and `till`, the date
	 * range of the audit action chart (Y-m-d); the optional `registerId` and
	 * `schemaId`; `hours`, the look-back of the statistics (default: 24); `limit`,
	 * the number of most active objects (default: 10); and `panels`, the
	 * comma-separated panel keys to answer (default: every panel).
	 *
	 * @return JSONResponse `{panel: {status, data}}` per panel, or 403 for a non-admin.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getPanels(): JSONResponse {
		$query = $this->query();

		return $this->panelsFor(request: $query->panelRequest(), panels: $query->text(name: 'panels'));
	}//end getPanels()

	/**
	 * The answers of the panels a caller asked for, for an administrator.
	 *
	 * @param DashboardPanelRequest $request The scope, window and date range of the panels.
	 * @param string|null           $panels  Comma-separated panel keys to answer (default: every panel).
	 *
	 * @return JSONResponse `{panel: {status, data}}` per panel, or 403 for a non-admin.
	 */
	private function panelsFor(DashboardPanelRequest $request, ?string $panels): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		$reads = self::onlyPanels(reads: $this->panelReads(request: $request), panels: $panels);

		// The two object charts count the same tables: count each once.
		return new JSONResponse(
			data: $this->dashboardService->countingPairsOnce(
				work: fn (): array => self::answersOf(reads: $reads)
			)
		);
	}//end panelsFor()

	/**
	 * The panel reads a caller asked for.
	 *
	 * A page that shows only the charts (register and schema details) asks for
	 * those four and is not made to wait for the statistics it does not show.
	 * No list (or an empty one) asks for every panel; a key that names no panel
	 * is left out.
	 *
	 * @param array<string, \Closure(): JSONResponse> $reads  The panel reads by key.
	 * @param string|null                             $panels Comma-separated panel keys, or null.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	private static function onlyPanels(array $reads, ?string $panels): array {
		$wanted = array_filter(array_map('trim', explode(',', (string) $panels)), static fn (string $key): bool => $key !== '');
		if ($wanted === []) {
			return $reads;
		}

		return array_intersect_key($reads, array_flip($wanted));
	}//end onlyPanels()

	/**
	 * Each dashboard panel's read, by panel key, through its own endpoint.
	 *
	 * @param DashboardPanelRequest $request The scope, window and date range of the panels.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 */
	private function panelReads(DashboardPanelRequest $request): array {
		return array_merge($this->chartReads(request: $request), $this->statisticReads(window: $request->window));
	}//end panelReads()

	/**
	 * The chart panels' reads, by panel key.
	 *
	 * @param DashboardPanelRequest $request The scope, window and date range of the panels.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 */
	private function chartReads(DashboardPanelRequest $request): array {
		$scope = $request->window->scope;

		return [
			'auditTrailActions'  => fn (): JSONResponse => $this->auditActionChart(request: $request),
			'objectsByRegister'  => fn (): JSONResponse => $this->getObjectsByRegisterChart(registerId: $scope->registerId, schemaId: $scope->schemaId),
			'objectsBySchema'    => fn (): JSONResponse => $this->getObjectsBySchemaChart(registerId: $scope->registerId, schemaId: $scope->schemaId),
			'objectsBySize'      => fn (): JSONResponse => $this->getObjectsBySizeChart(registerId: $scope->registerId, schemaId: $scope->schemaId),
		];
	}//end chartReads()

	/**
	 * The statistics panels' reads, by panel key.
	 *
	 * @param ActivityWindow $window The scope, look-back hours and limit of the panels.
	 *
	 * @return array<string, \Closure(): JSONResponse>
	 */
	private function statisticReads(ActivityWindow $window): array {
		return [
			'auditTrailStats'    => fn (): JSONResponse => $this->auditStatistics(scope: $window->scope, hours: $window->hours),
			'actionDistribution' => fn (): JSONResponse => $this->auditDistribution(scope: $window->scope, hours: $window->hours),
			'mostActiveObjects'  => fn (): JSONResponse => $this->mostActive(window: $window),
		];
	}//end statisticReads()

	/**
	 * The status and body of each panel read, by panel key.
	 *
	 * A read that throws although its endpoint catches (a bad date) answers 500
	 * with the message, like the endpoint's own failure answer.
	 *
	 * @param array<string, \Closure(): JSONResponse> $reads The panel reads by key.
	 *
	 * @return array<string, array{status: int, data: mixed}>
	 */
	private static function answersOf(array $reads): array {
		$answers = [];
		foreach ($reads as $key => $read) {
			try {
				$response = $read();
				$answers[$key] = ['status' => $response->getStatus(), 'data' => $response->getData()];
			} catch (\Exception $e) {
				$answers[$key] = ['status' => 500, 'data' => ['error' => $e->getMessage()]];
			}
		}

		return $answers;
	}//end answersOf()

	/**
	 * The objects with the most audit activity in a window, for an administrator.
	 *
	 * @param ActivityWindow $window The register/schema scope, the limit and the look-back hours.
	 *
	 * @return JSONResponse The objects, 403 for anyone else, or 500 with the logged failure.
	 */
	private function mostActive(ActivityWindow $window): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			$data = $this->dashboardService->auditReads()->getMostActiveObjects(window: $window);
			return new JSONResponse(data: $data);
		} catch (\Exception $e) {
			return $this->mostActiveFailure(window: $window, error: $e);
		}//end try
	}//end mostActive()

	/**
	 * Log a failed most-active read with its window and answer 500 with the message.
	 *
	 * @param ActivityWindow $window The register/schema scope, the limit and the look-back hours.
	 * @param \Exception     $error  Why the read failed.
	 *
	 * @return JSONResponse The 500.
	 */
	private function mostActiveFailure(ActivityWindow $window, \Exception $error): JSONResponse {
		$this->logMostActiveFailure(window: $window, error: $error);

		return new JSONResponse(
			data: [
				'error' => 'Failed to retrieve most active objects: ' . $error->getMessage(),
			],
			statusCode: 500
		);
	}//end mostActiveFailure()

	/**
	 * Log a failed most-active read with its window and trace.
	 *
	 * @param ActivityWindow $window The register/schema scope, the limit and the look-back hours.
	 * @param \Exception     $error  Why the read failed.
	 *
	 * @return void
	 */
	private function logMostActiveFailure(ActivityWindow $window, \Exception $error): void {
		$this->session->logger->error(
			message: '[DashboardController] Error retrieving most active objects: ' . $error->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'register_id' => $window->scope->registerId,
				'schema_id' => $window->scope->schemaId,
				'limit' => $window->limit,
				'hours' => $window->hours,
				'trace' => $error->getTraceAsString(),
			]
		);
	}//end logMostActiveFailure()

	/**
	 * Answer an analytics read for an administrator: 403 for anyone else, 500 with the message when it fails.
	 *
	 * The admin check runs before the read, so nothing is computed for a non-admin.
	 *
	 * @param \Closure(): array<string, mixed> $read The read.
	 *
	 * @return JSONResponse The read's data, or the refusal or failure.
	 */
	private function adminRead(\Closure $read): JSONResponse {
		if ($this->isCurrentUserAdmin() === false) {
			return new JSONResponse(['error' => 'Admin privileges required'], 403);
		}

		try {
			return new JSONResponse(data: $read());
		} catch (\Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end adminRead()

	/**
	 * The analytics query parameters of the current request.
	 *
	 * @return DashboardQuery The parameters.
	 */
	private function query(): DashboardQuery {
		return new DashboardQuery(request: $this->request);
	}//end query()

	/**
	 * A date from a query parameter, or null when there is none.
	 *
	 * @param string|null $value The Y-m-d parameter.
	 *
	 * @return DateTime|null
	 *
	 * @throws \Exception When the value is not a date.
	 */
	private static function dateOrNull(?string $value): ?DateTime {
		if ($value === null) {
			return null;
		}

		return new DateTime($value);
	}//end dateOrNull()
}//end class
