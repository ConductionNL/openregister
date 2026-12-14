<?php

/**
 * LinkedEntityController
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/linked-entity-types/spec.md#requirement-reverse-lookup-across-tables
 * @spec openspec/specs/linked-entity-types/spec.md#requirement-remove-link-entities-and-mappers
 * @spec openspec/specs/linked-entity-types/spec.md
 * @spec openspec/specs/linked-entity-types/spec.md
 */

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\LinkedEntityControllerServices;
use OCA\OpenRegister\Controller\Support\LinkRemoval;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\EntityLink;
use OCA\OpenRegister\Service\LinkedEntityServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Generic controller for managing linked Nextcloud entities on objects and entities.
 *
 * Replaces per-type controllers (EmailsController, etc.) with a unified API.
 *
 * @category Controller
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
class LinkedEntityController extends Controller {
	/**
	 * The linked entity service
	 *
	 * @var LinkedEntityServiceInterface
	 */
	private readonly LinkedEntityServiceInterface $linkedEntityService;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Active user session for caller identity
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for admin checks
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The collaborators; its ownMail answers the reverse lookup of a caller who is not an administrator
	 * @var LinkedEntityControllerServices
	 */
	private readonly LinkedEntityControllerServices $services;

	/**
	 * Constructor for LinkedEntityController.
	 *
	 * @param IRequest $request The request object
	 * @param LinkedEntityControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		LinkedEntityControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->linkedEntityService = $services->linkedEntityService;
		$this->logger = $services->session->logger;
		$this->userSession = $services->session->userSession;
		$this->groupManager = $services->session->groupManager;
		$this->services = $services;
	}//end __construct()

	/**
	 * Check whether the currently authenticated user is a Nextcloud administrator.
	 *
	 * Register/schema link mutations change register/schema configuration, and
	 * reverseLookup scans across all tenants (RBAC/multitenancy intentionally
	 * disabled — see LinkedEntityService, TODO #1273); both are admin-only.
	 *
	 * @return bool True if a user is signed in and belongs to the admin group.
	 */
	private function isCurrentUserAdmin(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groupManager->isAdmin($user->getUID());
	}//end isCurrentUserAdmin()

	/**
	 * The refusal for a caller who is not an administrator.
	 *
	 * @return JSONResponse 403
	 */
	private function adminRequired(): JSONResponse {
		return new JSONResponse(['error' => 'Admin privileges required'], 403);
	}//end adminRequired()

	/**
	 * The link the request body names by its `id`.
	 *
	 * @param string $type The link type
	 *
	 * @return EntityLink|JSONResponse The link, or a 400 when the id is missing
	 */
	private function requestedLink(string $type): EntityLink|JSONResponse {
		$body = $this->request->getParams();
		$entityId = $body['id'] ?? null;

		if ($entityId === null || $entityId === '') {
			return new JSONResponse(['error' => 'Missing required field: id'], 400);
		}

		return new EntityLink(type: $type, entityId: (string)$entityId);
	}//end requestedLink()

	// SEC-CTRL-8: CSRF protection retained — this is an SPA-called authenticated write
	// (axios sends the CSRF token); #[NoCSRFRequired] removed.

	/**
	 * Add a linked entity to an object.
	 *
	 * POST /api/objects/{uuid}/_linked/{type}
	 *
	 * @param string $uuid The object UUID
	 * @param string $type The linked entity type (mail, contacts, etc.)
	 *
	 * @return JSONResponse The updated linked IDs
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[NoAdminRequired]
	public function addObjectLink(string $uuid, string $type): JSONResponse {
		try {
			$link = $this->requestedLink(type: $type);
			if ($link instanceof JSONResponse) {
				return $link;
			}

			$result = $this->linkedEntityService->addLink(objectUuid: $uuid, link: $link);

			return new JSONResponse(['_' . $type => $result]);
		} catch (Exception $e) {
			return $this->writeFailed(exception: $e, request: ['action' => 'addObjectLink', 'uuid' => $uuid, 'type' => $type]);
		}
	}//end addObjectLink()

	/**
	 * Answer a failed write: a write denial is a 403 (SEC-CTRL-4), any other failure a logged 400.
	 *
	 * @param Exception            $exception The failure.
	 * @param array<string, mixed> $request   The `action` that failed and the request's identifiers, logged in this order.
	 *
	 * @return JSONResponse The 403 or 400 response.
	 */
	private function writeFailed(Exception $exception, array $request): JSONResponse {
		if ($exception instanceof NotAuthorizedException) {
			return new JSONResponse(['error' => $exception->getMessage()], 403);
		}

		$action = $request['action'];
		unset($request['action']);

		return $this->failed(
			logMessage: '[LinkedEntityController] '.$action.' failed',
			context: [...$request, 'error' => $exception->getMessage()]
		);
	}//end writeFailed()

	/**
	 * Log a failed request and answer it with a 400 carrying the error.
	 *
	 * @param string               $logMessage What failed.
	 * @param array<string, mixed> $context    The request's identifiers and the `error` message.
	 *
	 * @return JSONResponse The 400 response.
	 */
	private function failed(string $logMessage, array $context): JSONResponse {
		$this->logger->error($logMessage, $context);

		return new JSONResponse(['error' => $context['error']], 400);
	}//end failed()

	// SEC-CTRL-8: CSRF protection retained — SPA-called authenticated write; #[NoCSRFRequired] removed.

	/**
	 * Remove a linked entity from an object.
	 *
	 * DELETE /api/objects/{uuid}/_linked/{type}/{entityId}
	 *
	 * @param string $uuid The object UUID
	 * @param string $type The linked entity type
	 * @param string $entityId The entity ID to remove
	 *
	 * @return JSONResponse The updated linked IDs
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-remove-link-entities-and-mappers
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[NoAdminRequired]
	public function removeObjectLink(string $uuid, string $type, string $entityId): JSONResponse {
		return $this->removeLink(removal: new LinkRemoval(objectUuid: $uuid, type: $type, entityId: $entityId));
	}//end removeObjectLink()

	/**
	 * Remove a linked entity from an object; a write denial is a 403, any other failure a logged 400.
	 *
	 * @param LinkRemoval $removal The object, the linked entity type and the entity.
	 *
	 * @return JSONResponse The updated linked IDs
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-remove-link-entities-and-mappers
	 */
	private function removeLink(LinkRemoval $removal): JSONResponse {
		try {
			$result = $this->linkedEntityService->removeLink(
				$removal->objectUuid,
				new EntityLink(type: $removal->type, entityId: $removal->entityId)
			);

			return new JSONResponse(['_' . $removal->type => $result]);
		} catch (Exception $e) {
			return $this->writeFailed(
				exception: $e,
				request: ['action' => 'removeObjectLink', 'uuid' => $removal->objectUuid, 'type' => $removal->type, 'entityId' => $removal->entityId]
			);
		}
	}//end removeLink()

	// SEC-CTRL-8: CSRF protection retained — SPA-called authenticated write; #[NoCSRFRequired] removed.

	/**
	 * Add a linked entity to a register.
	 *
	 * POST /api/registers/{uuid}/_linked/{type}
	 *
	 * @param string $uuid The register UUID
	 * @param string $type The linked entity type
	 *
	 * @return JSONResponse The updated linked IDs
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[NoAdminRequired]
	public function addRegisterLink(string $uuid, string $type): JSONResponse {
		// SEC-CTRL: admin-only — mutates register configuration.
		if ($this->isCurrentUserAdmin() === false) {
			return $this->adminRequired();
		}

		try {
			$link = $this->requestedLink(type: $type);
			if ($link instanceof JSONResponse) {
				return $link;
			}

			$result = $this->linkedEntityService->addLinkToRegister(registerUuid: $uuid, link: $link);

			return new JSONResponse(['_' . $type => $result]);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		}
	}//end addRegisterLink()

	// SEC-CTRL-8: CSRF protection retained — SPA-called authenticated write; #[NoCSRFRequired] removed.

	/**
	 * Add a linked entity to a schema.
	 *
	 * POST /api/schemas/{uuid}/_linked/{type}
	 *
	 * @param string $uuid The schema UUID
	 * @param string $type The linked entity type
	 *
	 * @return JSONResponse The updated linked IDs
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[NoAdminRequired]
	public function addSchemaLink(string $uuid, string $type): JSONResponse {
		// SEC-CTRL: admin-only — mutates schema configuration.
		if ($this->isCurrentUserAdmin() === false) {
			return $this->adminRequired();
		}

		try {
			$link = $this->requestedLink(type: $type);
			if ($link instanceof JSONResponse) {
				return $link;
			}

			$result = $this->linkedEntityService->addLinkToSchema(schemaUuid: $uuid, link: $link);

			return new JSONResponse(['_' . $type => $result]);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		}
	}//end addSchemaLink()

	/**
	 * Reverse lookup: find all objects and entities linked to a specific entity.
	 *
	 * GET /api/linked/{type}/{entityId}
	 *
	 * @param string $type The linked entity type (mail, contacts, etc.)
	 * @param string $entityId The entity ID to search for
	 *
	 * @return JSONResponse Array of linked objects and entities
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md#requirement-reverse-lookup-across-tables
	 * @spec openspec/specs/linked-entity-types/spec.md
	 * @spec openspec/specs/integration-email/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function reverseLookup(string $type, string $entityId): JSONResponse {
		// SEC-CTRL: LinkedEntityService::reverseLookup scans magic tables with RBAC
		// and multitenancy off. An admin gets the scan as is; anybody else only
		// for mail in their own Mail account, and only the objects they may read.
		// A mail named by its RFC Message-ID answers, for everybody, only the
		// objects the caller may read.
		$messageId = $this->services->byMessageId->messageIdOf(type: $type, entityId: $entityId);
		if ($messageId !== null) {
			return $this->services->byMessageId->answer(messageId: $messageId);
		}

		if ($this->isCurrentUserAdmin() === false) {
			return $this->ownMailLookup(type: $type, entityId: $entityId);
		}

		return $this->adminLookup(type: $type, entityId: $entityId);
	}//end reverseLookup()

	/**
	 * The reverse lookup for a non-admin: only mail in their own Mail account, only the objects they may read.
	 *
	 * @param string $type     The linked entity type.
	 * @param string $entityId The entity ID to search for.
	 *
	 * @return JSONResponse The objects, or 403 when the type is not mail.
	 */
	private function ownMailLookup(string $type, string $entityId): JSONResponse {
		if ($this->services->ownMail->handles(type: $type) === false) {
			return $this->adminRequired();
		}

		return $this->services->ownMail->answer(type: $type, entityId: $entityId);
	}//end ownMailLookup()

	/**
	 * The reverse lookup for an admin: the scan across every magic table as is.
	 *
	 * @param string $type     The linked entity type.
	 * @param string $entityId The entity ID to search for.
	 *
	 * @return JSONResponse The results and their total, or a logged 400.
	 */
	private function adminLookup(string $type, string $entityId): JSONResponse {
		try {
			$results = $this->linkedEntityService->reverseLookup($type, $entityId);

			return new JSONResponse(['results' => $results, 'total' => count($results)]);
		} catch (Exception $e) {
			return $this->failed(
				logMessage: '[LinkedEntityController] reverseLookup failed',
				context: ['type' => $type, 'entityId' => $entityId, 'error' => $e->getMessage()]
			);
		}
	}//end adminLookup()
}//end class
