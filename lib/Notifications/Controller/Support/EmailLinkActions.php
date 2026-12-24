<?php

/**
 * OpenRegister email link actions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Notifications\Service\EmailService;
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
	 * Email service.
	 *
	 * @var EmailService
	 */
	private readonly EmailService $emailService;

	/**
	 * Creates and removes the email links.
	 *
	 * @var EmailLinkWriter
	 */
	private readonly EmailLinkWriter $writer;

	/**
	 * Reads the named object and answers the update right.
	 *
	 * @var EmailObjectAccess
	 */
	private readonly EmailObjectAccess $access;

	/**
	 * Take the object, email and permission services of the API.
	 *
	 * @param IRequest                 $request  The current request.
	 * @param EmailsControllerServices $services The service bundles of the emails API.
	 */
	public function __construct(
		private readonly IRequest $request,
		EmailsControllerServices $services,
	) {
		$this->emailService     = $services->domain->emailService;
		$this->writer           = new EmailLinkWriter(request: $request, services: $services);
		$this->access           = new EmailObjectAccess(
			objectService: $services->objectAccess->objectService,
			permissions: $services->objectAccess->permissions
		);
	}//end __construct()

	/**
	 * List the email links of the object a reference names, mail being available.
	 *
	 * @param ObjectRef $ref The register, schema and object id.
	 *
	 * @return JSONResponse JSON response with email links
	 */
	public function list(ObjectRef $ref): JSONResponse {
		try {
			$object = $this->access->readable(ref: $ref);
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
	 * @param ObjectEntity $object The object.
	 *
	 * @return array The email links.
	 */
	private function linksOf(ObjectEntity $object): array {
		$params = $this->request->getParams();
		$limit = ListQuery::UNBOUNDED;
		if (isset($params['limit']) === true) {
			$limit = (int)$params['limit'];
		}

		$offset = null;
		if (isset($params['offset']) === true) {
			$offset = (int)$params['offset'];
		}

		return $this->emailService->getEmailsForObject($object->getUuid(), new ListQuery(limit: $limit, offset: $offset));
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
	private function writableObject(ObjectRef $ref): ObjectEntity|JSONResponse {
		$object = $this->access->readable(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		if ($this->access->mayUpdate(object: $object) === false) {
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
	 */
	public function link(ObjectRef $ref): JSONResponse {
		try {
			return $this->onWritable(
				ref: $ref,
				action: fn (ObjectEntity $object): JSONResponse => $this->writer->link(object: $object)
			);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->linkFailure(exception: $e);
		}//end try
	}//end link()

	/**
	 * The answer to a failed link: 409, 403 and 404 keep their code, anything else is 400.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse The error response.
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
	 */
	public function unlink(ObjectRef $ref, string $emailId): JSONResponse {
		try {
			return $this->onWritable(
				ref: $ref,
				action: fn (ObjectEntity $object): JSONResponse => $this->writer->unlink(object: $object, emailId: $emailId)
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
}//end class
