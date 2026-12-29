<?php

/**
 * SubjectExportController — the data subject's own export, over HTTP.
 *
 * Three routes: ask, read the state back, take the file. The middle one exists
 * because the assembly is a background job, so a caller needs a way to find out
 * whether the answer is ready without guessing at a download that would 404.
 *
 * `@NoAdminRequired`, because an article 20 request is handled by a handler or
 * by the subject themselves, and the assembler is already RBAC and tenant
 * scoped. Reach is guarded in the service: an export belongs to the account
 * that asked for it, and an administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\GdprRequestParams;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportRequest;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCP\IRequest;

/**
 * Requests, reports and delivers a data subject's own export.
 */
class SubjectExportController extends Controller {
	/**
	 * The optional request fields.
	 *
	 * @var GdprRequestParams
	 */
	private readonly GdprRequestParams $params;

	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request The request.
	 * @param SubjectExportServiceInterface $exports The export service.
	 * @param DateInputParserInterface      $dates   Parses the dates the request names.
	 */
	public function __construct(
		IRequest $request,
		private readonly SubjectExportServiceInterface $exports,
		DateInputParserInterface $dates,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->params = new GdprRequestParams(request: $request, dates: $dates);
	}//end __construct()

	/**
	 * POST /api/gdpr/subject-exports — ask for everything held about a subject.
	 *
	 * Body: `subject` (required), `type` (optional PII type), `request`
	 * (optional data subject request id). The assembly runs as a background
	 * job, so this answers immediately with a pending export.
	 *
	 * @return JSONResponse The recorded request.
	 *
	 * @NoAdminRequired
	 * @no-admin-idor-exempt Guarded downstream: the assembler is
	 *   DataSubjectRequestService::assembleAccessExport, which loads every object via
	 *   MagicMapper::find(_rbac:true,_multitenancy:true), so a caller only ever exports what it may read.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function create(): JSONResponse {
		$subject = $this->params->castTrimmed(key: 'subject');
		if ($subject === null) {
			return new JSONResponse(
				data: ['error' => 'subject is required'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		$export = $this->exports->requestFor(request: $this->exportRequest(subject: $subject));

		return new JSONResponse(data: $export->jsonSerialize());
	}//end create()

	/**
	 * The export a request asks for, of the given subject.
	 *
	 * @param string $subject The data subject.
	 *
	 * @return SubjectExportRequest
	 */
	private function exportRequest(string $subject): SubjectExportRequest {
		return new SubjectExportRequest(
			subject: $subject,
			type: $this->params->castTrimmed(key: 'type'),
			requestId: $this->params->castTrimmed(key: 'request')
		);
	}//end exportRequest()

	/**
	 * GET /api/gdpr/subject-exports/{id} — is it ready, and until when.
	 *
	 * @param string $id The export uuid.
	 *
	 * @return JSONResponse The export state.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded in-body: SubjectExportServiceInterface::load refuses an export the caller did not
	 *   request unless they are an administrator, and answers absent rather than forbidden so the existence of
	 *   a request about a data subject is not disclosed.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function show(string $id): JSONResponse {
		$export = $this->exports->load(uuid: $id);
		if ($export === null) {
			return new JSONResponse(
				data: ['error' => 'No subject export with that identifier exists.'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse(data: $export->jsonSerialize());
	}//end show()

	/**
	 * GET /api/gdpr/subject-exports/{id}/download — take the file.
	 *
	 * Refuses a link that outlived its expiry, and one whose assembly has not
	 * finished, before it assembles anything.
	 *
	 * @param string $id The export uuid.
	 *
	 * @return DataDownloadResponse|JSONResponse The file, or the refusal.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded in-body and downstream: as show(), plus the assembler's own
	 *   _rbac/_multitenancy scoping on every object it reads.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function download(string $id): DataDownloadResponse|JSONResponse {
		$bytes = $this->exports->download(uuid: $id);
		if ($bytes === null) {
			return $this->unavailable();
		}

		return new DataDownloadResponse(
			data: $bytes,
			filename: 'subject-export-' . $id . '.json',
			contentType: 'application/json'
		);
	}//end download()

	/**
	 * The refusal for an export that cannot be downloaded.
	 *
	 * Not ready, expired and absent answer alike, so the existence of a
	 * request about a data subject is not disclosed.
	 *
	 * @return JSONResponse HTTP 404.
	 */
	private function unavailable(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'SUBJECT_EXPORT_UNAVAILABLE',
				'message' => 'This export is not ready, has expired, or does not exist.',
			],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end unavailable()
}//end class
