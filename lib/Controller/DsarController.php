<?php

/**
 * AVG / GDPR data-subject rights controller.
 *
 * Exposes the four DSAR endpoints as a thin wrapper around `DsarService`.
 * Method/route names were renamed from Dutch (inzage/rectificatie/vergetelheid/portabiliteit)
 * by the `verwerkingsregister-i18n` change:
 *
 *   GET  /api/avg/access          — Art 15 right of access.
 *   POST /api/avg/rectification   — Art 16 right of rectification.
 *   POST /api/avg/erasure         — Art 17 right to erasure.
 *   GET  /api/avg/portability     — Art 20 right to data portability.
 *
 * Authorization gate: every endpoint requires admin. DSAR operations
 * span the entire register surface and bypass per-schema RBAC; only
 * the operator (typically a privacy officer or a designated DSAR
 * handler) should be able to drive them. Operators wishing to
 * delegate DSAR handling should add their delegate to the `admin`
 * group or run a dedicated DSAR app.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\AdminGroupMembership;
use OCA\OpenRegister\Controller\Support\DsarControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\AvgComplianceServiceInterface;
use OCA\OpenRegister\Service\DsarServiceInterface;
use OCA\OpenRegister\Service\DsarSubjectQuery;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * REST endpoints for AVG data-subject rights.
 */
class DsarController extends Controller {
	/**
	 * DSAR composition service.
	 *
	 * @var DsarServiceInterface
	 */
	private readonly DsarServiceInterface $dsarService;

	/**
	 * AVG compliance auditor.
	 *
	 * @var AvgComplianceServiceInterface
	 */
	private readonly AvgComplianceServiceInterface $complianceService;

	/**
	 * Current user (admin gate).
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager (admin gate).
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Active request.
	 * @param DsarControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		DsarControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->dsarService = $services->dsarService;
		$this->complianceService = $services->complianceService;
		$this->userSession = $services->userSession;
		$this->groupManager = $services->groupManager;

	}//end __construct()

	/**
	 * GET /api/avg/access — Art 15 right of access.
	 *
	 * Query parameters:
	 *   - `subject` (required) — value to look up (email, BSN, name, …).
	 *   - `type`    (optional) — restrict to a specific GdprEntity type.
	 *   - `mode`    (optional) — `exact` (default) or `ilike` (substring).
	 *
	 * Returns:
	 *   - 200 with `{subject, type, count, results}` on success.
	 *   - 422 when `subject` is missing.
	 *   - 403 when caller is not admin.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function access(): JSONResponse {
		$subject = $this->requestedSubject();
		if ($subject instanceof JSONResponse) {
			return $subject;
		}

		$results = $this->objectsForSubject(subject: $subject);

		return new JSONResponse(
			data: [
				'subject' => $subject,
				'type' => $this->request->getParam(key: 'type'),
				'count' => count($results),
				'results' => $results,
			]
		);

	}//end access()

	/**
	 * GET /api/avg/portability — Art 20 right to data portability.
	 *
	 * Same surface as `access` but the envelope is reduced to the
	 * machine-readable export shape: only the object payloads + minimal
	 * provenance, no GdprEntity match annotations.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function portability(): JSONResponse {
		$subject = $this->requestedSubject();
		if ($subject instanceof JSONResponse) {
			return $subject;
		}

		return new JSONResponse(data: $this->portabilityExport(subject: $subject));

	}//end portability()

	/**
	 * The Art 20 export of one data subject: every object that references them.
	 *
	 * @param string $subject The data subject
	 *
	 * @return array{subject: string, generated: string, count: int, objects: array} The export
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	private function portabilityExport(string $subject): array {
		$exportObjects = array_map(
			static fn (array $row) => $row['object'],
			$this->objectsForSubject(subject: $subject)
		);

		return [
			'subject' => $subject,
			'generated' => date('c'),
			'count' => count($exportObjects),
			'objects' => $exportObjects,
		];

	}//end portabilityExport()

	/**
	 * POST /api/avg/erasure — Art 17 right to erasure.
	 *
	 * Body parameters:
	 *   - `subject` (required)
	 *   - `type`    (optional)
	 *   - `dryRun`  (optional bool — when true, returns matches without
	 *                erasing; useful for confirmation UX before the
	 *                operator clicks "really erase").
	 *
	 * The deletion itself is audit-logged for legal defence — the
	 * configured DSAR processing activity provides the legal basis for
	 * keeping the deletion record.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function erasure(): JSONResponse {
		$subject = $this->requestedSubject();
		if ($subject instanceof JSONResponse) {
			return $subject;
		}

		$dryRun = filter_var(
			$this->request->getParam(key: 'dryRun', default: false),
			FILTER_VALIDATE_BOOLEAN
		);

		$summary = $this->dsarService->eraseObjectsFor(
			query: new DsarSubjectQuery(subject: $subject, type: $this->typeParam(), mode: 'exact'),
			dryRun: $dryRun
		);

		return new JSONResponse(data: $summary);
	}//end erasure()

	/**
	 * POST /api/avg/rectification — Art 16 right to rectification.
	 *
	 * Body parameters:
	 *   - `objectId` (required, int) — internal id of the object to update.
	 *   - `changes`  (required, object) — property → new value map.
	 *
	 * The update is attributed to the configured DSAR processing
	 * activity via the per-action override on `ObjectEntity`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function rectification(): JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->forbidden();
		}

		$request = $this->rectificationRequest();
		if ($request instanceof JSONResponse) {
			return $request;
		}

		[$objectId, $changes] = $request;

		return self::rectified(
			objectId: $objectId,
			updated: $this->dsarService->rectifyObjectForSubject(objectId: $objectId, changes: $changes)
		);
	}//end rectification()

	/**
	 * The answer of a rectification: the updated object, or 404 when it was not found or not updated.
	 *
	 * @param int                       $objectId The object the rectification named.
	 * @param array<string, mixed>|null $updated  The updated object, or null.
	 *
	 * @return JSONResponse
	 */
	private static function rectified(int $objectId, ?array $updated): JSONResponse {
		if ($updated === null) {
			return new JSONResponse(
				data: ['error' => 'Object not found or update failed', 'objectId' => $objectId],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse(data: $updated);
	}//end rectified()

	/**
	 * The object id and the changes a rectification names, or the 422 refusal.
	 *
	 * @return array{0: int, 1: array<string, mixed>}|JSONResponse The pair, or the refusal
	 */
	private function rectificationRequest(): array|JSONResponse {
		$objectId = (int)($this->request->getParam(key: 'objectId') ?? 0);
		$changes  = $this->request->getParam(key: 'changes', default: []);
		if ($objectId === 0) {
			return $this->unprocessable(error: '`objectId` is required');
		}

		if (is_array($changes) === false || $changes === []) {
			return $this->unprocessable(error: '`changes` must be a non-empty object');
		}

		return [$objectId, $changes];
	}//end rectificationRequest()

	/**
	 * The subject a subject-rights request names, once the caller is known to be an admin.
	 *
	 * @return string|JSONResponse The non-empty subject, or the 403 / 422 refusal
	 */
	private function requestedSubject(): string|JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->forbidden();
		}

		$subject = (string)($this->request->getParam(key: 'subject') ?? '');
		if ($subject === '') {
			return $this->missingSubject();
		}

		return $subject;
	}//end requestedSubject()

	/**
	 * The objects that mention the subject, narrowed to the requested type and matched by the requested mode.
	 *
	 * @param string $subject The data subject
	 *
	 * @return array<int, array<string, mixed>> The matches
	 */
	private function objectsForSubject(string $subject): array {
		$mode = (string)($this->request->getParam(key: 'mode') ?? 'exact');

		return $this->dsarService->findObjectsFor(
			query: new DsarSubjectQuery(subject: $subject, type: $this->typeParam(), mode: $mode)
		);
	}//end objectsForSubject()

	/**
	 * The requested object type, or null for every type.
	 *
	 * @return string|null The type
	 */
	private function typeParam(): ?string {
		$type = $this->request->getParam(key: 'type');
		if ($type !== null && $type !== '') {
			return (string)$type;
		}

		return null;
	}//end typeParam()

	/**
	 * A 422 naming what is wrong with the request.
	 *
	 * @param string $error What is wrong
	 *
	 * @return JSONResponse 422
	 */
	private function unprocessable(string $error): JSONResponse {
		return new JSONResponse(
			data: ['error' => $error],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end unprocessable()

	/**
	 * GET /api/avg/compliance — run compliance checks.
	 *
	 * Currently exposes a single check: schemas where PII has been
	 * detected via the GdprEntity layer but no
	 * `x-openregister-processing-activity` annotation exists on the
	 * schema (or its enclosing register). More checks can land here
	 * as new compliance scenarios surface.
	 *
	 * Admin-only — compliance issues span the whole register surface
	 * and bypass per-schema RBAC.
	 *
	 * @return JSONResponse Compliance envelope.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function compliance(): JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->forbidden();
		}

		return new JSONResponse(data: $this->complianceService->runAllChecks());
	}//end compliance()

	/**
	 * Whether the active user is in the `admin` group.
	 *
	 * @return bool True when the active user is an admin.
	 */
	private function isAdmin(): bool {
		return AdminGroupMembership::ofCaller(userSession: $this->userSession, groupManager: $this->groupManager);
	}//end isAdmin()

	/**
	 * 403 envelope used by all admin-gated endpoints.
	 *
	 * @return JSONResponse Pre-baked 403.
	 */
	private function forbidden(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Admin privileges required to drive DSAR operations'],
			statusCode: Http::STATUS_FORBIDDEN
		);

	}//end forbidden()

	/**
	 * 422 envelope for missing `subject` parameter.
	 *
	 * @return JSONResponse Pre-baked 422.
	 */
	private function missingSubject(): JSONResponse {
		return new JSONResponse(
			data: ['error' => '`subject` query parameter is required'],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);

	}//end missingSubject()
}//end class
