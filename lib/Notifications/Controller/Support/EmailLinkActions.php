<?php

/**
 * EmailLinkActions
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Notifications\Service\EmailLinkRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Listing, linking and unlinking the emails of one object, behind the object's update right.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class EmailLinkActions {
	/**
	 * Take the request and the service bundles of the emails API.
	 *
	 * @param IRequest                 $request  The current request.
	 * @param EmailsControllerServices $services The service bundles of the emails API.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly EmailsControllerServices $services,
	) {
	}//end __construct()

	/**
	 * List the email links of the object a reference names, mail being available.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return JSONResponse JSON response with email links
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function list(ObjectRef $ref): JSONResponse {
		try {
			$object = $this->validateObject(ref: $ref);
			if ($object === null) {
				return new JSONResponse(['error' => 'Object not found'], 404);
			}

			return new JSONResponse($this->linksOf(object: $object));
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}//end try
	}//end list()

	/**
	 * The email links of an object, paged by the request's `limit` and `offset`.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The object.
	 *
	 * @return array The email links.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function linksOf(\OCA\OpenRegister\Db\ObjectEntity $object): array {
		$params = $this->request->getParams();
		$limit = ListQuery::UNBOUNDED;
		if (isset($params['limit']) === true) {
			$limit = (int)$params['limit'];
		}

		$offset = null;
		if (isset($params['offset']) === true) {
			$offset = (int)$params['offset'];
		}

		return $this->services->domain->emailService->getEmailsForObject($object->getUuid(), new ListQuery(limit: $limit, offset: $offset));
	}//end linksOf()

	/**
	 * The object a reference names when the caller may change it, else the refusal.
	 *
	 * A missing object is a 404 and the update right is asked before anything
	 * is written; a DoesNotExistException propagates to the caller's 404.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|JSONResponse The object, or the 404/403 refusal.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function writableObject(ObjectRef $ref): \OCA\OpenRegister\Db\ObjectEntity|JSONResponse {
		$object = $this->validateObject(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		if ($this->mayUpdate(object: $object) === false) {
			return new JSONResponse(['error' => 'You may not change this object, so you cannot change its emails.'], 403);
		}

		return $object;
	}//end writableObject()

	/**
	 * Run an action on the object a reference names when the caller may change it, else answer the refusal.
	 *
	 * Exceptions from the lookup or the action propagate to the caller's error mapping.
	 *
	 * @param ObjectRef $ref    The register, schema and object id.
	 * @param \Closure  $action The action on the writable object; answers the response.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function onWritable(ObjectRef $ref, \Closure $action): JSONResponse {
		$object = $this->writableObject(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return $action($object);
	}//end onWritable()

	/**
	 * Link the requested email to the object a reference names, mail being available.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return JSONResponse JSON response with the created email link
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function link(ObjectRef $ref): JSONResponse {
		try {
			return $this->onWritable(
				ref: $ref,
				action: fn (\OCA\OpenRegister\Db\ObjectEntity $object): JSONResponse => $this->linkRequested(object: $object)
			);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->linkFailure(exception: $e);
		}//end try
	}//end link()

	/**
	 * Link the email the request names to an object the caller may change.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The object.
	 *
	 * @return JSONResponse The created link (201), or 400 when the request names no email.
	 *
	 * @throws Exception When the account is not the caller's or the link cannot be made.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function linkRequested(\OCA\OpenRegister\Db\ObjectEntity $object): JSONResponse {
		$data = $this->request->getParams();

		if (empty($data['mailAccountId']) === true || empty($data['mailMessageId']) === true) {
			return new JSONResponse(
				['error' => 'mailAccountId and mailMessageId are required'],
				400
			);
		}

		$this->services->domain->emailLinkService->assertAccountOwnership(accountId: (int)$data['mailAccountId']);

		$link = $this->services->domain->emailService->linkEmail(request: self::linkRequest(object: $object, data: $data));

		return new JSONResponse($link, 201);
	}//end linkRequested()

	/**
	 * The link request for this object and the mail account and message the request names.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The object.
	 * @param array<string, mixed>              $data   The request parameters, with mailAccountId and mailMessageId.
	 *
	 * @return EmailLinkRequest The request.
	 */
	private static function linkRequest(\OCA\OpenRegister\Db\ObjectEntity $object, array $data): EmailLinkRequest {
		return new EmailLinkRequest(
			objectUuid: $object->getUuid(),
			registerId: (int)$object->getRegister(),
			mailAccountId: (int)$data['mailAccountId'],
			mailMessageId: (int)$data['mailMessageId']
		);
	}//end linkRequest()

	/**
	 * The answer to a failed link: 409, 403 and 404 keep their code, anything else is 400.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function linkFailure(Exception $exception): JSONResponse {
		$code = $exception->getCode();
		if ($code === 409) {
			return new JSONResponse(['error' => $exception->getMessage()], 409);
		}

		if ($code === 403 || $code === 404) {
			return new JSONResponse(['error' => $exception->getMessage()], $code);
		}

		return new JSONResponse(['error' => $exception->getMessage()], 400);
	}//end linkFailure()

	/**
	 * Remove an email link from the object a reference names, mail being available.
	 *
	 * @param ObjectRef $ref     The register, schema and object id.
	 * @param string    $emailId The email link ID
	 *
	 * @return JSONResponse JSON response confirming deletion
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function unlink(ObjectRef $ref, string $emailId): JSONResponse {
		try {
			return $this->onWritable(
				ref: $ref,
				action: fn (\OCA\OpenRegister\Db\ObjectEntity $object): JSONResponse => $this->unlinkOn(object: $object, emailId: $emailId)
			);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			if ($e->getCode() === 404) {
				return new JSONResponse(['error' => $e->getMessage()], 404);
			}

			return new JSONResponse(['error' => $e->getMessage()], 400);
		}//end try
	}//end unlink()

	/**
	 * Remove one of an object's email links; an object without a uuid has none.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object  The object the caller may change.
	 * @param string                           $emailId The email link ID
	 *
	 * @return JSONResponse The confirmation, or 404 when the object has no uuid.
	 *
	 * @throws Exception When the link is not this object's.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function unlinkOn(\OCA\OpenRegister\Db\ObjectEntity $object, string $emailId): JSONResponse {
		$objectUuid = $object->getUuid();
		if ($objectUuid === null || $objectUuid === '') {
			return new JSONResponse(['error' => 'Email link not found'], 404);
		}

		$this->services->domain->emailLinkService->unlinkEmail(objectUuid: $objectUuid, linkId: (int)$emailId);

		return new JSONResponse(['success' => true]);
	}//end unlinkOn()

	/**
	 * Validate that the object exists and return it.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|null The object or null
	 *
	 * @throws DoesNotExistException When no such object exists. Deliberately propagated rather
	 *                               than caught: every call site already wraps this helper and translates it to a 404.
	 *                               Swallowing it here would collapse "no such object" into the same null this method
	 *                               returns for other reasons, which the caller could no longer tell apart.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function validateObject(ObjectRef $ref): ?\OCA\OpenRegister\Db\ObjectEntity {
		$this->services->objectAccess->objectService->setRegister($ref->register);
		$this->services->objectAccess->objectService->setSchema($ref->schema);
		$this->services->objectAccess->objectService->setObject($ref->id);

		return $this->services->objectAccess->objectService->getObject();
	}//end validateObject()

	/**
	 * Whether the caller holds the `update` right editing the object requires.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when they do; false too when the schema cannot be read.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	private function mayUpdate(ObjectEntity $object): bool {
		$schema = $this->services->objectAccess->objectService->getCurrentSchemaEntity();
		if ($schema === null) {
			return false;
		}

		$ask = (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: null, objectOwner: $object->getOwner());
		return $this->services->objectAccess->permissions->hasPermission(ask: $ask->about(object: $object, register: null));
	}//end mayUpdate()
}//end class
