<?php

/**
 * OpenRegister email link writer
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\EmailLinkRequest;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Service\EmailLinkServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Creating and removing the email links of an object the caller may update.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class EmailLinkWriter {
	/**
	 * Email service.
	 *
	 * @var EmailService
	 */
	private readonly EmailService $emailService;

	/**
	 * Object-scoped email link reads and writes.
	 *
	 * @var EmailLinkServiceInterface
	 */
	private readonly EmailLinkServiceInterface $emailLinkService;

	/**
	 * Take the email services of the API.
	 *
	 * @param IRequest                 $request  The current request.
	 * @param EmailsControllerServices $services The service bundles of the emails API.
	 */
	public function __construct(
		private readonly IRequest $request,
		EmailsControllerServices $services,
	) {
		$this->emailService     = $services->domain->emailService;
		$this->emailLinkService = $services->domain->emailLinkService;
	}//end __construct()

	/**
	 * Link the email the request names to an object the caller may change.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The created link (201), or 400 when the request names no email.
	 *
	 * @throws Exception When the account is not the caller's or the link cannot be made.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function link(ObjectEntity $object): JSONResponse {
		$data = $this->request->getParams();

		if (empty($data['mailAccountId']) === true || empty($data['mailMessageId']) === true) {
			return new JSONResponse(
				['error' => 'mailAccountId and mailMessageId are required'],
				400
			);
		}

		$this->emailLinkService->assertAccountOwnership(accountId: (int)$data['mailAccountId']);

		$link = $this->emailService->linkEmail(
			request: new EmailLinkRequest(
				objectUuid: $object->getUuid(),
				registerId: (int)$object->getRegister(),
				mailAccountId: (int)$data['mailAccountId'],
				mailMessageId: (int)$data['mailMessageId']
			)
		);

		return new JSONResponse($link, 201);
	}//end link()

	/**
	 * Remove one of an object's email links; an object without a uuid has none.
	 *
	 * @param ObjectEntity $object The object the caller may change.
	 * @param string                           $emailId The email link ID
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
