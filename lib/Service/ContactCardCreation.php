<?php

/**
 * OpenRegister ContactCardCreation
 *
 * Finds the user's addressbook and writes the vCard text of a new contact.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\DAV\CardDAV\CardDavBackend;

/**
 * The new-contact side of ContactService: the addressbook it is created in and its vCard 3.0 text.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
final class ContactCardCreation {

	/**
	 * Constructor.
	 *
	 * @param CardDavBackend     $cardDavBackend Lists the user's addressbooks.
	 * @param LinkSessionRuntime $runtime        User session and logger.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function __construct(
		private readonly CardDavBackend $cardDavBackend,
		private readonly LinkSessionRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * The user's addressbook a new contact is created in.
	 *
	 * @return array The addressbook.
	 *
	 * @throws Exception When the user has none.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function requireUserAddressbook(): array {
		$addressbook = $this->findUserAddressbook();
		if ($addressbook === null) {
			throw new Exception('No addressbook found');
		}

		return $addressbook;
	}//end requireUserAddressbook()

	/**
	 * Find the user's default addressbook.
	 *
	 * @return array|null Addressbook data or null.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function findUserAddressbook(): ?array {
		$user = $this->runtime->userSession->getUser();
		if ($user === null) {
			return null;
		}

		$principal = 'principals/users/' . $user->getUID();
		$addressbooks = $this->cardDavBackend->getAddressBooksForUser($principal);

		if (empty($addressbooks) === true) {
			return null;
		}

		// Return first addressbook.
		return $addressbooks[0];
	}//end findUserAddressbook()
	/**
	 * The display name, email, phone and organisation of a new contact.
	 *
	 * Accepts both `fullName` (existing) and `displayName` (spec / dialog
	 * form field) as the human-readable label.
	 *
	 * @param array $data The caller's contact data.
	 *
	 * @return array{displayName: mixed, email: mixed, phone: mixed, org: mixed}
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function newContactFields(array $data): array {
		return [
			'displayName' => $data['displayName'] ?? $data['fullName'] ?? 'Unknown',
			'email' => $data['email'] ?? null,
			'phone' => $data['phone'] ?? null,
			'org' => $data['org'] ?? null,
		];
	}//end newContactFields()

	/**
	 * The vCard 3.0 text of a new contact tagged with the object it is linked to.
	 *
	 * @param ContactPlacement    $placement The linked object and the contact's role.
	 * @param array<string,mixed> $contact   uid, displayName, email, phone and org.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function newCardData(ContactPlacement $placement, array $contact): string {
		$lines = [
			'BEGIN:VCARD',
			'VERSION:3.0',
			'UID:' . $contact['uid'],
			'FN:' . $contact['displayName'],
		];
		$lines = array_merge($lines, self::optionalCardLines(contact: $contact), self::objectCardLines(placement: $placement));
		$lines[] = 'END:VCARD';

		return implode("\r\n", $lines) . "\r\n";
	}//end newCardData()

	/**
	 * The email, phone and organisation lines of a new card, for the fields that are set.
	 *
	 * @param array<string, mixed> $contact The contact's fields.
	 *
	 * @return list<string>
	 */
	private static function optionalCardLines(array $contact): array {
		$lines = [];
		if (empty($contact['email']) === false) {
			$lines[] = 'EMAIL;TYPE=INTERNET:' . $contact['email'];
		}

		if (empty($contact['phone']) === false) {
			$lines[] = 'TEL;TYPE=CELL:' . $contact['phone'];
		}

		if (empty($contact['org']) === false) {
			$lines[] = 'ORG:' . $contact['org'];
		}

		return $lines;
	}//end optionalCardLines()

	/**
	 * The lines that tie a new card to its object and role.
	 *
	 * @param ContactPlacement $placement The object and role.
	 *
	 * @return list<string>
	 */
	private static function objectCardLines(ContactPlacement $placement): array {
		$lines = ['X-OPENREGISTER-OBJECT:' . $placement->objectUuid];
		if ($placement->role !== null) {
			$lines[] = 'X-OPENREGISTER-ROLE:' . $placement->role;
		}

		return $lines;
	}//end objectCardLines()
}//end class
