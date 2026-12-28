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

use OCA\OpenRegister\Controller\Support\InboundMessageServices;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `GET /api/files/{fileId}/message`, `GET /api/files/{fileId}/message/frame` and
 * `POST /api/files/{fileId}/message/remote-content`.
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
	 * The message as the viewer shows it.
	 *
	 * @var InboundMessageView
	 */
	private readonly InboundMessageView $view;

	/**
	 * The reader.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request  The HTTP request.
	 * @param InboundMessageServices $services The controller's services.
	 */
	public function __construct(IRequest $request, InboundMessageServices $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->view        = $services->view;
		$this->userSession = $services->userSession;
		$this->logger      = $services->logger;
		$this->fileAccess = new CallerFileAccess(
			fileReadScope: $services->fileReadScope,
			userSession: $services->userSession,
			rootFolder: $services->rootFolder
		);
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
	 * The message body as the document of the tab's sandboxed frame, behind its own content security policy.
	 *
	 * A `srcdoc` frame inherits the Files page's policy, which allows no remote
	 * image, so a message whose reader allowed remote content still showed none
	 * (cov-pw-9). Served from its own route, the frame gets a policy of its own:
	 * nothing but data/cid images and inline styles while remote references are
	 * held, and http(s) images, styles and fonts once the reader allowed them for
	 * this message. Never scripts, forms, frames or connections; framable only
	 * by this instance.
	 *
	 * @param int $fileId The `.eml` file.
	 *
	 * @return DataDisplayResponse|JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function frame(int $fileId): DataDisplayResponse|JSONResponse {
		$answer = $this->answer(fileId: $fileId, allow: false);
		if ($answer->getStatus() !== 200) {
			return $answer;
		}

		$message  = $answer->getData();
		$response = new DataDisplayResponse(
			data: $this->frameDocument(html: (string) ($message['html'] ?? '')),
			headers: ['Content-Type' => 'text/html; charset=utf-8', 'Referrer-Policy' => 'no-referrer']
		);
		$response->setContentSecurityPolicy($this->framePolicy(remoteAllowed: ($message['remoteAllowed'] ?? false) === true));

		return $response;
	}//end frame()

	/**
	 * The frame's policy: remote images, styles and fonts only when the reader allowed them.
	 *
	 * @param bool $remoteAllowed Whether the reader allowed remote references for this message.
	 *
	 * @return EmptyContentSecurityPolicy
	 */
	private function framePolicy(bool $remoteAllowed): EmptyContentSecurityPolicy {
		$policy = new EmptyContentSecurityPolicy();
		$policy->allowInlineStyle(true);
		$policy->addAllowedFrameAncestorDomain("'self'");
		$sources = ['data:', 'cid:'];
		if ($remoteAllowed === true) {
			$sources = ['data:', 'cid:', 'https:', 'http:'];
			$policy->addAllowedStyleDomain('https:');
			$policy->addAllowedStyleDomain('http:');
		}

		self::allowSources(policy: $policy, sources: $sources);

		return $policy;
	}//end framePolicy()

	/**
	 * Allow images from every source, and fonts from every source but `cid:`.
	 *
	 * @param EmptyContentSecurityPolicy $policy  The frame's policy.
	 * @param list<string>               $sources The allowed sources.
	 *
	 * @return void
	 */
	private static function allowSources(EmptyContentSecurityPolicy $policy, array $sources): void {
		foreach ($sources as $source) {
			$policy->addAllowedImageDomain($source);
			if ($source !== 'cid:') {
				$policy->addAllowedFontDomain($source);
			}
		}
	}//end allowSources()

	/**
	 * The frame's document around the cleaned body.
	 *
	 * @param string $html The cleaned body markup.
	 *
	 * @return string
	 */
	private function frameDocument(string $html): string {
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">'
			.'<style>body{font-family:sans-serif;margin:8px;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style>'
			.'</head><body>'.$html.'</body></html>';
	}//end frameDocument()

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
			return $this->unreadable(fileId: $fileId, failure: $failure);
		}

		return self::messageResponse(message: $message);
	}//end answer()

	/**
	 * Log a message that could not be read, by its failure's class only, and answer 500.
	 *
	 * @param int       $fileId  The file.
	 * @param Throwable $failure Why it could not be read.
	 *
	 * @return JSONResponse
	 */
	private function unreadable(int $fileId, Throwable $failure): JSONResponse {
		$this->logger->error('[InboundMessageController] The message of file ' . $fileId . ' could not be read: ' . get_class($failure));
		return new JSONResponse(data: ['error' => 'The message could not be read.'], statusCode: 500);
	}//end unreadable()

	/**
	 * The message, or a 404 when the file is not a message.
	 *
	 * @param array<string, mixed>|null $message The message as the viewer shows it.
	 *
	 * @return JSONResponse
	 */
	private static function messageResponse(?array $message): JSONResponse {
		if ($message === null) {
			return new JSONResponse(data: ['error' => 'This file is not a message'], statusCode: 404);
		}

		return new JSONResponse(data: $message);
	}//end messageResponse()
}//end class
