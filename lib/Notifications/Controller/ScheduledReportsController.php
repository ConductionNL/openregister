<?php

/**
 * OpenRegister Scheduled Reports Controller
 *
 * REST CRUD for ScheduledReport rows (owner-scoped, admin sees all) plus a
 * run-now action that queues immediate execution.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller;

use OCA\OpenRegister\Kernel\Contracts\ReportCaller;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledReportUpdate;
use OCA\OpenRegister\Notifications\Controller\Support\ScheduledReportFailures;
use OCA\OpenRegister\Notifications\Controller\Support\ScheduledReportsControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * ScheduledReportsController handles CRUD + run-now for scheduled report exports.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
class ScheduledReportsController extends Controller {
	/**
	 * The report service, the job list and the session.
	 *
	 * @var ScheduledReportsControllerServices
	 */
	private readonly ScheduledReportsControllerServices $services;

	/**
	 * How a refusal or failure is answered.
	 *
	 * @var ScheduledReportFailures
	 */
	private readonly ScheduledReportFailures $failures;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param ScheduledReportsControllerServices $services The controller's services.
	 */
	public function __construct(
		IRequest $request,
		ScheduledReportsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->services = $services;
		$this->failures = new ScheduledReportFailures(logger: $services->session->logger);
	}//end __construct()

	/**
	 * Resolve the current user's uid, or null when anonymous.
	 *
	 * @return ?string
	 */
	private function resolveUserId(): ?string {
		$user = $this->services->session->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end resolveUserId()

	/**
	 * Whether the current user is a Nextcloud administrator.
	 *
	 * @return bool
	 */
	private function isCurrentUserAdmin(): bool {
		$user = $this->services->session->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->services->session->groupManager->isAdmin($user->getUID());
	}//end isCurrentUserAdmin()

	/**
	 * Build a 401 response for anonymous callers.
	 *
	 * @return JSONResponse
	 */
	private function authRequiredResponse(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
	}//end authRequiredResponse()

	/**
	 * List the current user's scheduled reports. Admins may pass `?all=true`
	 * to see every user's reports.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 *
	 * @SuppressWarnings(PHPMD.ElseExpression) Deliberate branch, not a
	 *     default-then-overwrite — see the inline comment: each arm must
	 *     run exactly one query, never both.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		$userId = $this->resolveUserId();
		if ($userId === null) {
			return $this->authRequiredResponse();
		}

		$wantsAll = filter_var($this->request->getParam('all', 'false'), FILTER_VALIDATE_BOOLEAN);

		// Deliberately branches (not "assign a default, then overwrite") so
		// a non-admin ?all=true request never triggers the all-rows query
		// path, and an admin ?all=true request never runs the owner-only
		// query it's about to discard.
		if ($wantsAll === true && $this->isCurrentUserAdmin() === true) {
			$reports = $this->services->service->findAllForAdmin();
		} else {
			$reports = $this->services->service->findForOwner(ownerUid: $userId);
		}

		$items = array_map(static fn ($r) => $r->jsonSerialize(), $reports);

		return new JSONResponse(data: ['results' => $items, 'total' => count($items)]);
	}//end index()

	/**
	 * Get a single scheduled report. Owner or admin only.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id): JSONResponse {
		$report = $this->accessibleReport(id: $id);
		if ($report instanceof JSONResponse) {
			return $report;
		}

		return new JSONResponse(data: $report->jsonSerialize());
	}//end show()

	/**
	 * Create a scheduled report owned by the current user.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$userId = $this->resolveUserId();
		if ($userId === null) {
			return $this->authRequiredResponse();
		}

		$data = $this->reportFields();

		if (($data['kind'] ?? null) === ScheduledReportInterface::KIND_CONNECTION_HEALTH && $this->isCurrentUserAdmin() === false) {
			return $this->failures->connectionReportForbidden();
		}

		return $this->createOwnedBy(data: $data, userId: $userId);
	}//end create()

	/**
	 * Create the report for its owner and answer 201, or the failure the service gave.
	 *
	 * @param array<string, mixed> $data   The report fields.
	 * @param string               $userId The owner.
	 *
	 * @return JSONResponse
	 */
	private function createOwnedBy(array $data, string $userId): JSONResponse {
		try {
			$report = $this->services->service->create(data: $data, ownerUid: $userId);
		} catch (\Throwable $e) {
			return $this->failures->ofCreate(e: $e);
		}

		return new JSONResponse(data: $report->jsonSerialize(), statusCode: 201);
	}//end createOwnedBy()

	/**
	 * Update an existing scheduled report. Owner or admin only.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[NoAdminRequired]
	public function update(int $id): JSONResponse {
		$userId = $this->resolveUserId();
		if ($userId === null) {
			return $this->authRequiredResponse();
		}

		$data = $this->reportFields();

		try {
			$caller = new ReportCaller(uid: $userId, isAdmin: $this->isCurrentUserAdmin());
			$report = $this->services->service->applyUpdate(update: new ScheduledReportUpdate(id: $id, data: $data, caller: $caller));
		} catch (\Throwable $e) {
			return $this->failures->ofUpdate(e: $e, id: $id);
		}

		return new JSONResponse(data: $report->jsonSerialize());
	}//end update()

	/**
	 * Delete a scheduled report. Owner or admin only.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 *
	 * @no-admin-idor-exempt Guarded downstream: ScheduledReportService::deleteAs runs assertMayAccess, which refuses (answered 404) unless the
	 *   caller owns the report or is an administrator.
	 */
	#[NoAdminRequired]
	public function destroy(int $id): JSONResponse {
		$userId = $this->resolveUserId();
		if ($userId === null) {
			return $this->authRequiredResponse();
		}

		try {
			$this->services->service->deleteAs(id: $id, caller: new ReportCaller(uid: $userId, isAdmin: $this->isCurrentUserAdmin()));
		} catch (\Throwable $e) {
			return $this->failures->ofDelete(e: $e, id: $id);
		}

		return new JSONResponse(data: null, statusCode: 204);
	}//end destroy()

	/**
	 * Queue an immediate execution of a scheduled report. Owner or admin only.
	 *
	 * Never runs the export inline in the request — always dispatches
	 * `ScheduledReportRunNowJob` via `IJobList::add()` and returns 202.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	#[NoAdminRequired]
	public function runNow(int $id): JSONResponse {
		$report = $this->accessibleReport(id: $id);
		if ($report instanceof JSONResponse) {
			return $report;
		}

		$this->services->queueRunNow(reportId: $report->getId());

		$this->services->session->logger->info(
			message: '[ScheduledReportsController] Queued run-now for scheduled report',
			context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $report->getId()]
		);

		return new JSONResponse(data: ['queued' => true], statusCode: 202);
	}//end runNow()

	/**
	 * The report a caller asked for, or the answer refusing it.
	 *
	 * Unknown and inaccessible reports answer the same 404.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return ScheduledReportInterface|JSONResponse The report, or a 401/404 response.
	 */
	private function accessibleReport(int $id): ScheduledReportInterface|JSONResponse {
		$userId = $this->resolveUserId();
		if ($userId === null) {
			return $this->authRequiredResponse();
		}

		try {
			$report = $this->services->service->find(id: $id);
			$this->services->service->assertMayAccess(report: $report, caller: new ReportCaller(uid: $userId, isAdmin: $this->isCurrentUserAdmin()));
		} catch (\Throwable $e) {
			return $this->failures->ofAccess(e: $e);
		}

		return $report;
	}//end accessibleReport()

	/**
	 * The request parameters a create or update writes: every key not starting with `_`.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function reportFields(): array {
		$data = $this->request->getParams();
		foreach (array_keys($data) as $key) {
			if (str_starts_with($key, '_') === true) {
				unset($data[$key]);
			}
		}

		return $data;
	}//end reportFields()
}//end class
