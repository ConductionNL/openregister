<?php

/**
 * The inbound message viewer's API: a collected mail, remote references held until the reader allows them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `GET /api/files/{fileId}/message` and `POST /api/files/{fileId}/message/remote-content`.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
class InboundMessageController extends Controller {

	/**
	 * The one "can the caller open this file" check.
	 *
	 * @var CallerFileAccess
	 */
	private readonly CallerFileAccess $fileAccess;

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request       HTTP request.
	 * @param InboundMessageView $view          The message as the viewer shows it.
	 * @param IUserSession       $userSession   The reader.
	 * @param IRootFolder        $rootFolder    Root folder for the per-user file access check.
	 * @param LoggerInterface    $logger        Logger.
	 * @param FileReadScope|null $fileReadScope The object read rule for an object's file.
	 */
	public function __construct(
		IRequest $request,
		private readonly InboundMessageView $view,
		private readonly IUserSession $userSession,
		IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
		?FileReadScope $fileReadScope = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->fileAccess = new CallerFileAccess(fileReadScope: $fileReadScope, userSession: $userSession, rootFolder: $rootFolder);
	}//end __construct()

	/**
	 * The message, its remote references held unless the reader allowed them for it.
	 *
	 * @param int $fileId The `.eml` file.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function show(int $fileId): JSONResponse {
		return $this->answer(fileId: $fileId, allow: false);
	}//end show()

	/**
	 * Allow remote references for this one message; the choice is recorded.
	 *
	 * @param int $fileId The `.eml` file.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function allowRemote(int $fileId): JSONResponse {
		return $this->answer(fileId: $fileId, allow: true);
	}//end allowRemote()

	/**
	 * Check access, then show or allow.
	 *
	 * @param int  $fileId The file.
	 * @param bool $allow  Whether this request allows remote references.
	 *
	 * @return JSONResponse
	 */
	private function answer(int $fileId, bool $allow): JSONResponse {
		$user = $this->userSession->getUser();
		// 404, not 403, so a non-reader cannot probe which file ids exist.
		if ($user === null || $this->fileAccess->mayOpen(fileId: $fileId) === false) {
			return new JSONResponse(data: ['error' => 'File not found or access denied'], statusCode: 404);
		}

		try {
			$message = match ($allow) {
				true => $this->view->allowRemote(fileId: $fileId, uid: $user->getUID()),
				false => $this->view->show(fileId: $fileId, uid: $user->getUID()),
			};
		} catch (Throwable $failure) {
			$this->logger->error('[InboundMessageController] The message of file ' . $fileId . ' could not be read: ' . get_class($failure));
			return new JSONResponse(data: ['error' => 'The message could not be read.'], statusCode: 500);
		}

		if ($message === null) {
			return new JSONResponse(data: ['error' => 'This file is not a message'], statusCode: 404);
		}

		return new JSONResponse(data: $message);
	}//end answer()
}//end class
