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
 * Writes the link row of a person on an object: a user link through
 * UserLinkWriter, which reads the account, or a contact link through
 * ContactService, which keeps the vCard in step.
 *
 * Built by {@see PersonLinkService}.
 *
 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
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
	 * Write the link of the person a payload names, on the object, in the role.
	 *
	 * @param PersonLinkTarget     $target  The object: its uuid, register and schema.
	 * @param string|null          $role    The role, already checked.
	 * @param array<string, mixed> $payload `userId`, or `addressbookId` and `contactUri`.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception 400 when the payload names no person.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function write(PersonLinkTarget $target, ?string $role, array $payload): ContactLink {
		return $this->linkContact(placement: new PersonLinkPlacement(target: $target, role: $role), payload: $payload);
	}//end write()

	/**
	 * Write the link: a user link when a user id is given, else a contact link
	 * through ContactService, which keeps the vCard in step.
	 *
	 * @param PersonLinkPlacement  $placement The object linked to, and the role.
	 * @param array<string, mixed> $payload   `userId`, or `addressbookId` and `contactUri`.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception 400 when the payload names no contact.
	 */
	private function linkContact(PersonLinkPlacement $placement, array $payload): ContactLink {
		$target = $placement->target;
		$role   = $placement->role;
		$userId = trim((string)($payload['userId'] ?? ''));
		if ($userId !== '') {
			return $this->targets->userLinks->write(
				request: new UserLinkRequest(objectUuid: $target->objectUuid, registerId: $target->registerId, schemaId: $target->schemaId, userId: $userId),
				role: $role
			);
		}

		$contact = [(int)($payload['addressbookId'] ?? 0), trim((string)($payload['contactUri'] ?? ''))];

		return $this->linkAddressbookContact(placement: $placement, contact: $contact);
	}//end linkContact()

	/**
	 * Write a contact link through ContactService, which keeps the vCard in step.
	 *
	 * @param PersonLinkPlacement      $placement The object linked to, and the role.
	 * @param array{0: int, 1: string} $contact   The addressbook id and the trimmed contact uri.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception 400 when the payload names no contact.
	 */
	private function linkAddressbookContact(PersonLinkPlacement $placement, array $contact): ContactLink {
		if ($contact[0] <= 0 || $contact[1] === '') {
			throw new Exception('Either userId or addressbookId+contactUri is required', 400);
		}

		$contacts = $this->targets->contacts;

		return $contacts->linkCard(
			card: new ContactCardRef(addressbookId: $contact[0], contactUri: $contact[1]),
			placement: $this->contactPlacement(placement: $placement)
		);
	}//end linkAddressbookContact()

	/**
	 * Where an addressbook contact is linked: the person link's object and role.
	 *
	 * @param PersonLinkPlacement $placement The object and the role.
	 *
	 * @return ContactPlacement
	 */
	private function contactPlacement(PersonLinkPlacement $placement): ContactPlacement {
		$target = $placement->target;

		return new ContactPlacement(
			objectUuid: $target->objectUuid,
			registerId: $target->registerId,
			schemaId: $target->schemaId,
			role: $placement->role
		);
	}//end contactPlacement()
}//end class
