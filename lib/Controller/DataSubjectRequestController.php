<?php

/**
 * OpenRegister consumable GDPR data-subject-request controller.
 *
 * HTTP surface over {@see \OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService}
 * for leaf apps that drive data-subject rights over REST. Unlike
 * {@see \OCA\OpenRegister\Controller\DsarController} (admin-only, cross-tenant),
 * these endpoints are `@NoAdminRequired`: they run as the authenticated handler
 * and rely on the service's RBAC + tenant scoping so a caller only ever reaches
 * objects it is authorised to read or mutate.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Event\DataSubjectErasedEvent;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestServiceInterface;
use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use OCA\OpenRegister\Service\Gdpr\ProcessingFlag;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;

/**
 * RBAC + tenant scoped data-subject-rights endpoints.
 */
class DataSubjectRequestController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param DataSubjectRequestServiceInterface $service The consumable DSR service.
	 * @param IEventDispatcher $dispatcher Announces a carried-out erasure to leaf apps.
	 */
	public function __construct(
		IRequest $request,
		private readonly DataSubjectRequestServiceInterface $service,
		private readonly IEventDispatcher $dispatcher,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * GET /api/gdpr/subject-data — discover a subject's objects (art-15/20).
	 *
	 * Query params: `subject` (required), `type` (optional), `mode`
	 * (`exact`|`ilike`). RBAC + tenant scoped.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded downstream: DataSubjectRequestService loads every matched object through
	 *   MagicMapper::find with _rbac:true and _multitenancy:true (the cross-org IDOR access-control filter);
	 *   unauthorised subject ids resolve to no rows. Admin DSAR case-management lives in the separate
	 *   DsarController (ADR-047).
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function subjectData(): JSONResponse {
		$subject = (string)($this->request->getParam(key: 'subject') ?? '');
		if ($subject === '') {
			return $this->missingSubject();
		}

		$results = $this->service->findSubjectData(
			query: new SubjectQuery(
				subjectId: $subject,
				type: $this->optionalType(),
				mode: (string)($this->request->getParam(key: 'mode') ?? 'exact')
			)
		);

		return new JSONResponse(data: ['subject' => $subject, 'count' => count($results), 'results' => $results]);
	}//end subjectData()

	/**
	 * GET /api/gdpr/access-export — portable export of a subject's data (art-15/20).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded downstream: as subjectData; every object is loaded via
	 *   MagicMapper::find(_rbac:true,_multitenancy:true), so only objects the caller may read are exported.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function accessExport(): JSONResponse {
		$subject = (string)($this->request->getParam(key: 'subject') ?? '');
		if ($subject === '') {
			return $this->missingSubject();
		}

		$bundle = $this->service->assembleAccessExport(
			subjectId: $subject,
			type: $this->optionalType()
		);

		return new JSONResponse(data: $bundle);
	}//end accessExport()

	/**
	 * POST /api/gdpr/rectify — correct a single object (art-16).
	 *
	 * Body: `object` (id/uuid, required), `changes` (object, required).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @no-admin-idor-exempt Guarded downstream: DataSubjectRequestService::rectify loads the object via
	 *   MagicMapper::find(_rbac:true,_multitenancy:true); an unauthorised or absent id yields 404 and the write
	 *   is re-scoped with the same flags.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function rectify(): JSONResponse {
		$objectId = (string)($this->request->getParam(key: 'object') ?? '');
		$changes = $this->request->getParam(key: 'changes');
		if ($objectId === '' || is_array($changes) === false) {
			return $this->badRequest(message: 'object and changes are required');
		}

		return self::updatedOrNotFound(result: $this->service->rectify(objectIdentifier: $objectId, changes: $changes));
	}//end rectify()

	/**
	 * POST /api/gdpr/erase — erase a subject's data (art-17).
	 *
	 * Body: `subject` (required), `type` (optional), `eraseMode`
	 * (`pseudonymise`|`whole-object`), `dryRun` (bool). Objects under legal
	 * hold / immutable status are reported as `held`, never erased.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @no-admin-idor-exempt Guarded downstream: each discovered object is loaded via
	 *   MagicMapper::find(_rbac:true,_multitenancy:true); unauthorised loads are excluded and saveObject
	 *   re-enforces _rbac + _multitenancy.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function erase(): JSONResponse {
		$subject = trim((string)($this->request->getParam(key: 'subject') ?? ''));
		if ($subject === '') {
			return $this->missingSubject();
		}

		$erasure = $this->erasureRequest(subject: $subject);
		$summary = $this->service->erase(request: $erasure);
		$this->announce(erasure: $erasure, summary: $summary);

		return new JSONResponse(data: $summary);
	}//end erase()

	/**
	 * The erasure the request body asks for.
	 *
	 * @param string $subject The trimmed, non-empty subject.
	 *
	 * @return ErasureRequest The subject, type filter, erase mode and dry-run switch.
	 */
	private function erasureRequest(string $subject): ErasureRequest {
		return new ErasureRequest(
			subjectId: $subject,
			type: $this->optionalType(),
			eraseMode: (string)($this->request->getParam(key: 'eraseMode') ?? DataSubjectRequestServiceInterface::ERASE_MODE_PSEUDONYMISE),
			dryRun: filter_var($this->request->getParam(key: 'dryRun'), FILTER_VALIDATE_BOOLEAN)
		);
	}//end erasureRequest()

	/**
	 * Announce a real erasure to the apps; a dry run announces nothing.
	 *
	 * @param ErasureRequest       $erasure The erasure as requested.
	 * @param array<string, mixed> $summary What the service carried out.
	 *
	 * @return void
	 */
	private function announce(ErasureRequest $erasure, array $summary): void {
		if ($erasure->dryRun === true) {
			return;
		}

		$this->dispatcher->dispatchTyped(new DataSubjectErasedEvent(request: $erasure, summary: $summary));
	}//end announce()

	/**
	 * POST /api/gdpr/restrict — set/clear processing restriction (art-18).
	 *
	 * Body: `object` (required), `restricted` (bool), `reason` (optional).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @no-admin-idor-exempt Guarded downstream: DataSubjectRequestService::setRestriction loads the object via
	 *   MagicMapper::find(_rbac:true,_multitenancy:true); a null result yields 404.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function restrict(): JSONResponse {
		$objectId = (string)($this->request->getParam(key: 'object') ?? '');
		if ($objectId === '') {
			return $this->badRequest(message: 'object is required');
		}

		$flag = $this->processingFlag(activeParameter: 'restricted');
		return self::updatedOrNotFound(result: $this->service->setRestriction(objectIdentifier: $objectId, flag: $flag));
	}//end restrict()

	/**
	 * POST /api/gdpr/object — set/clear objection (art-21).
	 *
	 * Body: `object` (required), `objected` (bool), `reason` (optional).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @no-admin-idor-exempt Guarded downstream: DataSubjectRequestService::setObjection loads the object via
	 *   MagicMapper::find(_rbac:true,_multitenancy:true); a null result yields 404.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function objection(): JSONResponse {
		$objectId = (string)($this->request->getParam(key: 'object') ?? '');
		if ($objectId === '') {
			return $this->badRequest(message: 'object is required');
		}

		$flag = $this->processingFlag(activeParameter: 'objected');
		return self::updatedOrNotFound(result: $this->service->setObjection(objectIdentifier: $objectId, flag: $flag));
	}//end objection()

	/**
	 * Resolve the optional `type` query/body parameter to a string|null.
	 *
	 * @return string|null
	 */
	private function optionalType(): ?string {
		$type = $this->request->getParam(key: 'type');
		if ($type === null || $type === '') {
			return null;
		}

		return (string)$type;
	}//end optionalType()

	/**
	 * The processing flag a restrict or objection request asks for: the given boolean parameter and an optional reason.
	 *
	 * @param string $activeParameter The parameter that switches the flag on or off.
	 *
	 * @return ProcessingFlag
	 */
	private function processingFlag(string $activeParameter): ProcessingFlag {
		return new ProcessingFlag(
			active: filter_var($this->request->getParam(key: $activeParameter), FILTER_VALIDATE_BOOLEAN),
			reason: (string)($this->request->getParam(key: 'reason') ?? '')
		);
	}//end processingFlag()

	/**
	 * The updated object envelope, or 404 when the object was not found, not authorised or immutable.
	 *
	 * @param array<string, mixed>|null $result The service's answer.
	 *
	 * @return JSONResponse
	 */
	private static function updatedOrNotFound(?array $result): JSONResponse {
		if ($result === null) {
			return new JSONResponse(data: ['error' => 'Object not found, not authorised, or immutable'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $result);
	}//end updatedOrNotFound()

	/**
	 * 422 — the required `subject` parameter is missing.
	 *
	 * @return JSONResponse
	 */
	private function missingSubject(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Missing required parameter: subject'],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);

	}//end missingSubject()

	/**
	 * 400 — a required body parameter is missing/invalid.
	 *
	 * @param string $message Human-readable reason.
	 *
	 * @return JSONResponse
	 */
	private function badRequest(string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_BAD_REQUEST);
	}//end badRequest()
}//end class
