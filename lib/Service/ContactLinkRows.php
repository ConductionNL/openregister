<?php

/**
 * Contact link rows
 *
 * Builds new contact link rows and copies vCard fields, placement, role and
 * who-linked-it onto them. Pure row shaping, no storage. Split out of ContactService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;

/**
 * Builds and fills contact link rows.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
class ContactLinkRows {
	/**
	 * Copy the cached vCard fields onto a link row.
	 *
	 * @param ContactLink                     $link   The link row.
	 * @param array<string, int|string|null> $fields The fields, from linkFields().
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function applyLinkFields(ContactLink $link, array $fields): void {
		$link->setAddressbookId($fields['addressbookId']);
		$link->setContactUri($fields['contactUri']);
		$link->setDisplayName($fields['displayName']);
		$link->setEmail($fields['email']);
		$link->setPhone($fields['phone']);
		$link->setOrg($fields['org']);
		$link->setAvatarUrl($fields['avatarUrl']);
	}//end applyLinkFields()

	/**
	 * Put a link row on the placement's register and, when given, its schema.
	 *
	 * @param ContactLink      $link      The link row.
	 * @param ContactPlacement $placement Where it is linked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function place(ContactLink $link, ContactPlacement $placement): void {
		$link->setRegisterId($placement->registerId);
		$this->applySchema(link: $link, schemaId: $placement->schemaId);
	}//end place()

	/**
	 * Record who linked the row, and when.
	 *
	 * @param ContactLink $link The link row.
	 * @param string      $uid  The linking user's id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function stampLinkedBy(ContactLink $link, string $uid): void {
		$link->setLinkedBy($uid);
		$link->setLinkedAt(new DateTime());
	}//end stampLinkedBy()

	/**
	 * Set the schema of a link when one is given.
	 *
	 * @param ContactLink $link     The link row.
	 * @param int|null    $schemaId The schema id, or null to leave it.
	 *
	 * @return void
	 */
	private function applySchema(ContactLink $link, ?int $schemaId): void {
		if ($schemaId !== null) {
			$link->setSchemaId($schemaId);
		}
	}//end applySchema()

	/**
	 * A new, unsaved link of a contact to an object.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $contactUid The vCard UID.
	 *
	 * @return ContactLink The link.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function newLink(string $objectUuid, string $contactUid): ContactLink {
		$link = new ContactLink();
		$link->setObjectUuid($objectUuid);
		$link->setContactUid($contactUid);
		return $link;
	}//end newLink()

	/**
	 * The DB record of a contact just created in an addressbook, before who linked it.
	 *
	 * @param ContactPlacement     $placement The object, register, schema and role.
	 * @param array<string, mixed> $contact   The contact's uid and fields, its addressbook id and its URI.
	 *
	 * @return ContactLink The unsaved link.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function newContactLink(ContactPlacement $placement, array $contact): ContactLink {
		$link = new ContactLink();
		$link->setObjectUuid($placement->objectUuid);
		$this->place(link: $link, placement: $placement);

		$link->setContactUid($contact['uid']);
		$link->setAddressbookId($contact['addressbookId']);
		$link->setContactUri($contact['contactUri']);
		$link->setDisplayName($contact['displayName']);
		$link->setEmail($contact['email']);
		$link->setPhone($contact['phone']);
		$link->setOrg($contact['org']);
		// PHOTO not set yet — fall back to the per-uid Contacts route.
		$link->setAvatarUrl('/index.php/apps/contacts/photo/' . rawurlencode($contact['uid']));
		$link->setRole($placement->role);

		return $link;
	}//end newContactLink()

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
}//end class
