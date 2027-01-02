<?php

/**
 * OpenRegister NewContactCard
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The vCard text of a contact that is created from an object and linked to it.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
final class NewContactCard {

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
	public function text(ContactPlacement $placement, array $contact): string {
		$lines = [
			'BEGIN:VCARD',
			'VERSION:3.0',
			'UID:' . $contact['uid'],
			'FN:' . $contact['displayName'],
		];
		$lines = array_merge($lines, self::optionalLines(contact: $contact), self::objectLines(placement: $placement));
		$lines[] = 'END:VCARD';

		return implode("\r\n", $lines) . "\r\n";
	}//end text()

	/**
	 * The email, phone and organisation lines of a new card, for the fields that are set.
	 *
	 * @param array<string, mixed> $contact The contact's fields.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private static function optionalLines(array $contact): array {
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
	}//end optionalLines()

	/**
	 * The lines that tie a new card to its object and role.
	 *
	 * @param ContactPlacement $placement The object and role.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private static function objectLines(ContactPlacement $placement): array {
		$lines = ['X-OPENREGISTER-OBJECT:' . $placement->objectUuid];
		if ($placement->role !== null) {
			$lines[] = 'X-OPENREGISTER-ROLE:' . $placement->role;
		}

		return $lines;
	}//end objectLines()
}//end class
