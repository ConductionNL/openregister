<?php

/**
 * ObjectEmailLinks
 *
 * The object lookup, update right and link writes behind the object email API.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Notifications\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Notifications\Service\EmailLinkRequest;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * What the object email API does with an object once a reference names it.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
final class ObjectEmailLinks {

	/**
	 * Create the helper.
	 *
	 * @param EmailsControllerServices $services The service bundles of the API.
	 * @param IRequest                 $request  The HTTP request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly EmailsControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The object a reference names, or null when it does not resolve.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return ObjectEntity|null The object or null
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such object exists; callers translate it to a 404.
	 */
	public function find(ObjectRef $ref): ?ObjectEntity {
		$objects = $this->services->objectAccess->objectService;
		$objects->setRegister($ref->register);
		$objects->setSchema($ref->schema);
		$objects->setObject($ref->id);

		return $objects->getObject();
	}//end find()

	/**
	 * The email links of an object, paged by the request's `limit` and `offset`.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array The email links.
	 */
	public function linksOf(ObjectEntity $object): array {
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
	 * @return ObjectEntity|JSONResponse The object, or the 404/403 refusal.
	 */
	public function writable(ObjectRef $ref): ObjectEntity|JSONResponse {
		$object = $this->find(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		if ($this->mayUpdate(object: $object) === false) {
			return new JSONResponse(['error' => 'You may not change this object, so you cannot change its emails.'], 403);
		}

		return $object;
	}//end writable()

	/**
	 * Link the email the request names to an object the caller may change.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The created link (201), or 400 when the request names no email.
	 *
	 * @throws Exception When the account is not the caller's or the link cannot be made.
	 */
	public function link(ObjectEntity $object): JSONResponse {
		$data = $this->request->getParams();

		if (empty($data['mailAccountId']) === true || empty($data['mailMessageId']) === true) {
			return new JSONResponse(['error' => 'mailAccountId and mailMessageId are required'], 400);
		}

		$this->services->domain->emailLinkService->assertAccountOwnership(accountId: (int)$data['mailAccountId']);

		return new JSONResponse($this->linked(object: $object, data: $data), 201);
	}//end link()

	/**
	 * Link the named email to the object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $data   The request parameters naming the account and message.
	 *
	 * @return EmailLink The created link.
	 *
	 * @throws Exception When the link cannot be made.
	 */
	private function linked(ObjectEntity $object, array $data): EmailLink {
		return $this->services->domain->emailService->linkEmail(
			request: new EmailLinkRequest(
				objectUuid: $object->getUuid(),
				registerId: (int)$object->getRegister(),
				mailAccountId: (int)$data['mailAccountId'],
				mailMessageId: (int)$data['mailMessageId']
			)
		);
	}//end linked()

	/**
	 * Remove one of an object's email links; an object without a uuid has none.
	 *
	 * @param ObjectEntity $object  The object the caller may change.
	 * @param string       $emailId The email link ID
	 *
	 * @return JSONResponse The confirmation, or 404 when the object has no uuid.
	 *
	 * @throws Exception When the link is not this object's.
	 */
	public function unlink(ObjectEntity $object, string $emailId): JSONResponse {
		$objectUuid = $object->getUuid();
		if ($objectUuid === null || $objectUuid === '') {
			return new JSONResponse(['error' => 'Email link not found'], 404);
		}

		$this->services->domain->emailLinkService->unlinkEmail(objectUuid: $objectUuid, linkId: (int)$emailId);

		return new JSONResponse(['success' => true]);
	}//end unlink()

	/**
	 * Link the requested email to the object a reference names when the caller may change it.
	 *
	 * Exceptions from the lookup or the link propagate to the caller's error mapping.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return JSONResponse The created link, or the refusal.
	 *
	 * @throws Exception When the link cannot be made.
	 */
	public function linkOn(ObjectRef $ref): JSONResponse {
		$object = $this->writable(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return $this->link(object: $object);
	}//end linkOn()

	/**
	 * Remove an email link from the object a reference names when the caller may change it.
	 *
	 * Exceptions from the lookup or the removal propagate to the caller's error mapping.
	 *
	 * @param ObjectRef $ref     The register, schema and object id.
	 * @param string    $emailId The email link ID
	 *
	 * @return JSONResponse The confirmation, or the refusal.
	 *
	 * @throws Exception When the link is not this object's.
	 */
	public function unlinkOn(ObjectRef $ref, string $emailId): JSONResponse {
		$object = $this->writable(ref: $ref);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return $this->unlink(object: $object, emailId: $emailId);
	}//end unlinkOn()

	/**
	 * Whether the caller holds the `update` right editing the object requires.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when they do; false too when the schema cannot be read.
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
