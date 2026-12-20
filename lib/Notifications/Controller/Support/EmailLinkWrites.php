<?php

/**
 * EmailLinkWrites
 *
 * Links and unlinks one email on an object the caller may change, and maps a
 * failed link onto its HTTP answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Notifications\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\EmailLinkRequest;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Service\EmailLinkServiceInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The write half of the email links of an object: link, unlink, link failure.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class EmailLinkWrites {

	/**
	 * Constructor.
	 *
	 * @param EmailService              $emailService     Makes the link.
	 * @param EmailLinkServiceInterface $emailLinkService Checks the account and removes a link.
	 */
	public function __construct(
		private readonly EmailService $emailService,
		private readonly EmailLinkServiceInterface $emailLinkService,
	) {
	}//end __construct()

	/**
	 * Link the email the request parameters name to an object the caller may change.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $params The request parameters (`mailAccountId`, `mailMessageId`).
	 *
	 * @return JSONResponse The created link (201), or 400 when the request names no email.
	 *
	 * @throws Exception When the account is not the caller's or the link cannot be made.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function link(ObjectEntity $object, array $params): JSONResponse {
		if (empty($params['mailAccountId']) === true || empty($params['mailMessageId']) === true) {
			return new JSONResponse(
				['error' => 'mailAccountId and mailMessageId are required'],
				400
			);
		}

		$this->emailLinkService->assertAccountOwnership(accountId: (int)$params['mailAccountId']);

		return new JSONResponse($this->emailService->linkEmail(request: $this->requestFor(object: $object, params: $params)), 201);
	}//end link()

	/**
	 * The link request for the email the request parameters name on an object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $params The request parameters (`mailAccountId`, `mailMessageId`).
	 *
	 * @return EmailLinkRequest The request.
	 */
	private function requestFor(ObjectEntity $object, array $params): EmailLinkRequest {
		return new EmailLinkRequest(
			objectUuid: $object->getUuid(),
			registerId: (int)$object->getRegister(),
			mailAccountId: (int)$params['mailAccountId'],
			mailMessageId: (int)$params['mailMessageId']
		);
	}//end requestFor()

	/**
	 * The answer to a failed link: 409, 403 and 404 keep their code, anything else is 400.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function linkFailure(Exception $exception): JSONResponse {
		$code = $exception->getCode();
		if ($code === 409 || $code === 403 || $code === 404) {
			return new JSONResponse(['error' => $exception->getMessage()], $code);
		}

		return new JSONResponse(['error' => $exception->getMessage()], 400);
	}//end linkFailure()

	/**
	 * Remove one of an object's email links; an object without a uuid has none.
	 *
	 * @param ObjectEntity $object  The object the caller may change.
	 * @param string       $emailId The email link ID
	 *
	 * @return JSONResponse The confirmation, or 404 when the object has no uuid.
	 *
	 * @throws Exception When the link is not this object's.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function unlink(ObjectEntity $object, string $emailId): JSONResponse {
		$objectUuid = $object->getUuid();
		if ($objectUuid === null || $objectUuid === '') {
			return new JSONResponse(['error' => 'Email link not found'], 404);
		}

		$this->emailLinkService->unlinkEmail(objectUuid: $objectUuid, linkId: (int)$emailId);

		return new JSONResponse(['success' => true]);
	}//end unlink()
}//end class
