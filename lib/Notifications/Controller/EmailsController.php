<?php

/**
 * EmailsController
 *
 * REST controller for email relation operations on OpenRegister objects.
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
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 * @spec openspec/specs/mail-sidebar/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Notifications\Controller\Support\EmailLinkActions;
use OCA\OpenRegister\Notifications\Controller\Support\EmailsControllerServices;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Notifications\Service\ReplyThreadService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * EmailsController handles email relation operations for objects in registers.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class EmailsController extends Controller {

	/**
	 * Email service.
	 *
	 * @var EmailService
	 */
	private readonly EmailService $emailService;

	/**
	 * Logger.
	 *
	 * @var \Psr\Log\LoggerInterface
	 */
	private readonly \Psr\Log\LoggerInterface $logger;

	/**
	 * Resolves reply headers onto objects, when available.
	 *
	 * @var ReplyThreadService|null
	 */
	private readonly ?ReplyThreadService $replyThreads;

	/**
	 * Listing, linking and unlinking the emails of one object.
	 *
	 * @var EmailLinkActions
	 */
	private readonly EmailLinkActions $links;

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request  HTTP request object
	 * @param EmailsControllerServices $services The service bundles of this API
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		EmailsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->emailService = $services->domain->emailService;
		$this->links = new EmailLinkActions(request: $request, services: $services);
		$this->logger = $services->platform->logger;
		$this->replyThreads = $services->replyThreads;
	}//end __construct()

	/**
	 * List all email links for a specific object.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 *
	 * @return JSONResponse JSON response with email links
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt Guarded downstream: validateObject() resolves the object through ObjectService (read RBAC + multitenancy), 404
	 *   otherwise; the listing is that readable object's own mail links.
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->listFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * Link an email to a specific object.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 *
	 * @return JSONResponse JSON response with the created email link
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function create(string $register, string $schema, string $id): JSONResponse {
		return $this->linkTo(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end create()

	/**
	 * Remove an email link from an object.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 * @param string $emailId The email link ID
	 *
	 * @return JSONResponse JSON response confirming deletion
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function destroy(string $register, string $schema, string $id, string $emailId): JSONResponse {
		return $this->unlinkFrom(ref: new ObjectRef(register: $register, schema: $schema, id: $id), emailId: $emailId);
	}//end destroy()

	/**
	 * The 501 answer when the Nextcloud Mail app is not installed, else null.
	 *
	 * @return JSONResponse|null The refusal, or null when mail is available.
	 */
	private function mailUnavailable(): ?JSONResponse {
		if ($this->emailService->isMailAvailable() === false) {
			return new JSONResponse(
				['error' => 'Nextcloud Mail app is not installed', 'code' => 'APP_NOT_AVAILABLE'],
				501
			);
		}

		return null;
	}//end mailUnavailable()

	/**
	 * List the email links of the object a reference names.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return JSONResponse JSON response with email links
	 */
	private function listFor(ObjectRef $ref): JSONResponse {
		return ($this->mailUnavailable() ?? $this->links->list(ref: $ref));
	}//end listFor()

	/**
	 * Link the requested email to the object a reference names.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return JSONResponse JSON response with the created email link
	 */
	private function linkTo(ObjectRef $ref): JSONResponse {
		return ($this->mailUnavailable() ?? $this->links->link(ref: $ref));
	}//end linkTo()

	/**
	 * Remove an email link from the object a reference names.
	 *
	 * @param ObjectRef $ref     The register, schema and object id.
	 * @param string                $emailId The email link ID
	 *
	 * @return JSONResponse JSON response confirming deletion
	 */
	private function unlinkFrom(ObjectRef $ref, string $emailId): JSONResponse {
		return ($this->mailUnavailable() ?? $this->links->unlink(ref: $ref, emailId: $emailId));
	}//end unlinkFrom()

	/**
	 * Search email links by sender.
	 *
	 * @return JSONResponse JSON response with matching email links
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Guarded downstream: EmailService::searchBySender scopes the
	 *   mailbox scan to the caller's own Mail accounts (oc_mail_accounts.user_id = session
	 *   UID) and returns [] for an anonymous session, so a caller only ever sees links for
	 *   mail their own accounts received.
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md
	 */
	public function search(): JSONResponse {
		return ($this->mailUnavailable() ?? $this->searchSender());
	}//end search()

	/**
	 * Search the caller's mail for the request's `sender`, mail being available.
	 *
	 * @return JSONResponse JSON response with matching email links
	 */
	private function searchSender(): JSONResponse {
		try {
			$params = $this->request->getParams();
			$sender = $params['sender'] ?? null;

			if (empty($sender) === true) {
				return new JSONResponse(['error' => 'sender parameter is required'], 400);
			}

			$results = $this->emailService->searchBySender($sender);

			return new JSONResponse(['results' => $results, 'total' => count($results)]);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end searchSender()

	/**
	 * Which object a reply threads onto, by its `In-Reply-To` and `References`.
	 *
	 * Answers `threaded`, `ambiguous` or `unthreaded`; the subject is never read.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Guarded downstream: ReplyThreadService keeps only objects the
	 *   caller can read through ObjectService::find() with RBAC and multitenancy on.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function resolve(): JSONResponse {
		if ($this->replyThreads === null) {
			return new JSONResponse(['error' => 'Reply threading is not available'], 501);
		}

		return new JSONResponse(
			$this->replyThreads->resolve(
				headers: [
					'In-Reply-To' => $this->request->getParam('inReplyTo', ''),
					'References' => $this->request->getParam('references', ''),
				]
			)
		);
	}//end resolve()

	/**
	 * Find objects linked to emails from a specific sender.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Guarded downstream: EmailService::searchBySender scopes the
	 *   mailbox scan to the caller's own Mail accounts (oc_mail_accounts.user_id = session
	 *   UID) and returns [] for an anonymous session.
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md
	 */
	public function bySender(): JSONResponse {
		$sender = $this->request->getParam('sender');

		if (empty($sender) === true) {
			return new JSONResponse(['error' => 'The sender parameter is required'], 400);
		}

		try {
			$result = $this->emailService->searchBySender($sender);
			return new JSONResponse($result);
		} catch (\Exception $e) {
			$this->logger->error('Failed to find objects by sender: {error}', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'Internal server error'], 500);
		}
	}//end bySender()
}//end class
