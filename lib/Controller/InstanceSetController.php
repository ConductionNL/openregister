<?php

/**
 * Serialise this instance as a portable set, download it, and load one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Admin-only: an instance set carries every register, so only an
 * administrator may write one or load one. Both run as bulk jobs; the job's
 * progress and per-row outcome are read through the bulk job endpoints.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class InstanceSetController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest               $request      The request.
	 * @param IUserSession           $userSession  The caller's session.
	 * @param IGroupManager          $groupManager Answers the admin check.
	 * @param InstanceSetJobs        $jobs         Queues the serialisation and the load.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly InstanceSetJobs $jobs,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Queue a serialisation of this instance.
	 *
	 * @return JSONResponse 202 with the bulk job, or 403 for a non-admin.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function serialise(): JSONResponse {
		$uid = $this->adminUid();
		if ($uid === null) {
			return $this->forbidden();
		}

		try {
			$job = $this->jobs->queueSerialise(uid: $uid, encryption: $this->encryptionBlock());
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(data: $job, statusCode: Http::STATUS_ACCEPTED);
	}//end serialise()

	/**
	 * Download the set a completed serialisation wrote.
	 *
	 * @param int $id The bulk job id.
	 *
	 * @return DataDownloadResponse|JSONResponse The set, or 403, or 409 when no set is ready.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	#[NoCSRFRequired]
	public function download(int $id): DataDownloadResponse|JSONResponse {
		if ($this->adminUid() === null) {
			return $this->forbidden();
		}

		try {
			$path = $this->jobs->setFileOf(id: $id);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_CONFLICT);
		}

		return $this->setDownload(id: $id, path: $path);
	}//end download()

	/**
	 * The written set as a download: encrypted bytes, or the plain JSON.
	 *
	 * @param int    $id   The bulk job id.
	 * @param string $path Where the serialisation wrote the set.
	 *
	 * @return DataDownloadResponse
	 */
	private function setDownload(int $id, string $path): DataDownloadResponse {
		$extension = 'json';
		$contentType = 'application/json';
		if (str_ends_with($path, '.'.InstanceSetJobs::ENCRYPTED_EXTENSION) === true) {
			$extension = InstanceSetJobs::ENCRYPTED_EXTENSION;
			$contentType = 'application/octet-stream';
		}

		return new DataDownloadResponse(
			data: (string)file_get_contents($path),
			filename: 'instance-set-'.$id.'.'.$extension,
			contentType: $contentType
		);
	}//end setDownload()

	/**
	 * Queue the load of an uploaded set into this instance.
	 *
	 * @return JSONResponse 202 with the bulk job, 400 without a file, or 403 for a non-admin.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function load(): JSONResponse {
		$uid = $this->adminUid();
		if ($uid === null) {
			return $this->forbidden();
		}

		$uploaded = $this->request->getUploadedFile('file');
		if (is_array($uploaded) === false || ($uploaded['tmp_name'] ?? '') === '') {
			return new JSONResponse(data: ['error' => 'No file uploaded'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return $this->queuedLoad(uid: $uid, filePath: (string)$uploaded['tmp_name']);
	}//end load()

	/**
	 * Queue the load of the uploaded file, with the request's encryption block.
	 *
	 * @param string $uid      The administrator who asked.
	 * @param string $filePath The uploaded file.
	 *
	 * @return JSONResponse 202 with the bulk job, or 400 when the set or its encryption block is refused.
	 */
	private function queuedLoad(string $uid, string $filePath): JSONResponse {
		try {
			$job = $this->jobs->queueLoad(uid: $uid, filePath: $filePath, encryption: $this->encryptionBlock());
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(data: $job, statusCode: Http::STATUS_ACCEPTED);
	}//end queuedLoad()

	/**
	 * The request's `encryption` block (exchange-encrypted-instance-export D-7), decoded when a form sent it as JSON text.
	 *
	 * @return mixed The block, or null when the request asks for none.
	 */
	private function encryptionBlock(): mixed {
		$block = $this->request->getParam('encryption');
		if (is_string($block) === true && $block !== '') {
			return json_decode($block, true);
		}

		return $block;
	}//end encryptionBlock()

	/**
	 * The caller's uid when they are an administrator, else null.
	 *
	 * @return string|null
	 */
	private function adminUid(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null || $this->groupManager->isAdmin($user->getUID()) === false) {
			return null;
		}

		return $user->getUID();
	}//end adminUid()

	/**
	 * The refusal for a non-admin.
	 *
	 * @return JSONResponse 403.
	 */
	private function forbidden(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Only administrators may serialise or load an instance set'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end forbidden()
}//end class
