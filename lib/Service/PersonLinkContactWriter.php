<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\ContactLink;

/**
 * Writes the link itself: a user link when a user id is given, else a contact link through ContactService,
 * which keeps the vCard in step.
 *
 * @spec openspec/specs/people-on-objects/spec.md
 */
final class PersonLinkContactWriter {
	/**
	 * @param PersonLinkTargets $targets The CardDAV side of a contact link and the account side of a user link.
	 */
	public function __construct(
		private readonly PersonLinkTargets $targets,
	) {
	}//end __construct()

	/**
	 * Write the link for a payload.
	 *
	 * @param PersonLinkPlacement  $placement The object linked to, and the role.
	 * @param array<string, mixed> $payload   `userId`, or `addressbookId` and `contactUri`.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception 400 when the payload names no contact.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function write(PersonLinkPlacement $placement, array $payload): ContactLink {
		$target = $placement->target;
		$userId = trim((string)($payload['userId'] ?? ''));
		if ($userId !== '') {
			return $this->targets->userLinks->write(
				request: new UserLinkRequest(objectUuid: $target->objectUuid, registerId: $target->registerId, schemaId: $target->schemaId, userId: $userId),
				role: $placement->role
			);
		}

		return $this->linkCard(placement: $placement, payload: $payload);
	}//end write()

	/**
	 * Write an addressbook contact link, keeping the vCard in step.
	 *
	 * @param PersonLinkPlacement  $placement The object linked to, and the role.
	 * @param array<string, mixed> $payload   `addressbookId` and `contactUri`.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception 400 when the payload names no contact.
	 */
	private function linkCard(PersonLinkPlacement $placement, array $payload): ContactLink {
		$card   = $this->cardRef(payload: $payload);
		$target = $placement->target;

		return $this->targets->contacts->linkCard(
			card: $card,
			placement: new ContactPlacement(
				objectUuid: $target->objectUuid,
				registerId: $target->registerId,
				schemaId: $target->schemaId,
				role: $placement->role
			)
		);
	}//end linkCard()

	/**
	 * The addressbook contact a payload names.
	 *
	 * @param array<string, mixed> $payload `addressbookId` and `contactUri`.
	 *
	 * @return ContactCardRef The contact.
	 *
	 * @throws Exception 400 when the payload names no contact.
	 */
	private function cardRef(array $payload): ContactCardRef {
		$addressbookId = (int)($payload['addressbookId'] ?? 0);
		$contactUri    = trim((string)($payload['contactUri'] ?? ''));
		if ($addressbookId <= 0 || $contactUri === '') {
			throw new Exception('Either userId or addressbookId+contactUri is required', 400);
		}

		return new ContactCardRef(addressbookId: $addressbookId, contactUri: $contactUri);
	}//end cardRef()
}//end class
