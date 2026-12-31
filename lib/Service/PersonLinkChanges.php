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

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use Throwable;

/**
 * Reads and changes the person links of an object: find, validity, note and role.
 *
 * @spec openspec/specs/people-on-objects/spec.md
 */
final class PersonLinkChanges {
	/**
	 * @param ContactLinkMapperInterface $links   The link rows.
	 * @param PersonLinkTargets          $targets The CardDAV side of a contact link and the account side of a user link.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PersonLinkTargets $targets,
	) {
	}//end __construct()

	/**
	 * The links an unlink removes: the one in the named role, else all of the person's on the object.
	 *
	 * @param PersonLinkRef $ref The object, the person, and only this role or null for all.
	 *
	 * @return array<int, ContactLink> The links.
	 *
	 * @throws Exception 404 when the named role's link does not exist.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
	 */
	public function unlinkTargets(PersonLinkRef $ref): array {
		if ($ref->role !== null) {
			return [$this->findLink(ref: $ref)];
		}

		$found = $this->linksOfPerson(ref: $ref);
		if ($found === []) {
			throw new Exception('Contact link not found', 404);
		}

		return $found;
	}//end unlinkTargets()

	/**
	 * Every link of the person on the object, whatever the role.
	 *
	 * @param PersonLinkRef $ref The object and the person.
	 *
	 * @return array<int, ContactLink> The links.
	 */
	private function linksOfPerson(PersonLinkRef $ref): array {
		$contactUid = $ref->contactUid;

		return array_values(
			array_filter(
				$this->links->findByObjectUuid($ref->objectUuid),
				static fn (ContactLink $link): bool => $link->getContactUid() === $contactUid
			)
		);
	}//end linksOfPerson()

	/**
	 * Set validity and note from a payload; a key absent is left alone, null or '' clears.
	 *
	 * @param ContactLink $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ContactLink The stored link, unchanged when the payload carried none of the keys.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function applyPeriodAndNote(ContactLink $link, array $payload): ContactLink {
		$periodSet = $this->applyPeriod(link: $link, payload: $payload);
		$noteSet   = $this->applyNote(link: $link, payload: $payload);
		if ($periodSet === false && $noteSet === false) {
			return $link;
		}

		return $this->links->update($link);
	}//end applyPeriodAndNote()

	/**
	 * Set the validity dates a payload carries; null or '' clears one.
	 *
	 * @param ContactLink $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool Whether the payload carried either date.
	 */
	private function applyPeriod(ContactLink $link, array $payload): bool {
		$touched = false;
		foreach (['validFrom' => 'setValidFrom', 'validUntil' => 'setValidUntil'] as $key => $setter) {
			if (array_key_exists($key, $payload) === true) {
				$link->{$setter}(self::dateOrNull(value: $payload[$key]));
				$touched = true;
			}
		}

		return $touched;
	}//end applyPeriod()

	/**
	 * Set the note a payload carries, trimmed; null or '' clears it.
	 *
	 * @param ContactLink $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool Whether the payload carried a note.
	 */
	private function applyNote(ContactLink $link, array $payload): bool {
		if (array_key_exists('note', $payload) === false) {
			return false;
		}

		$note = trim((string)($payload['note'] ?? ''));
		$link->setNote(null);
		if ($note !== '') {
			$link->setNote($note);
		}

		return true;
	}//end applyNote()

	/**
	 * Move a link to another role; a contact link's vCard follows.
	 *
	 * @param ContactLink $link The link.
	 * @param string|null $role The new role.
	 *
	 * @return ContactLink The stored link.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
	 */
	public function applyRole(ContactLink $link, ?string $role): ContactLink {
		if ($link->isUserLink() === false && $role !== null) {
			return $this->targets->contacts->updateRole(linkId: (int)$link->getId(), role: $role);
		}

		$link->setRole($role);

		return $this->links->update($link);
	}//end applyRole()

	/**
	 * One link of a person on an object: the role's when named, else the first.
	 *
	 * @param PersonLinkRef $ref The object, the person, and the role or null for the first link found.
	 *
	 * @return ContactLink The link.
	 *
	 * @throws Exception 404 when there is none.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
	 */
	public function findLink(PersonLinkRef $ref): ContactLink {
		$link = $this->lookup(ref: $ref);
		if ($link === null) {
			throw new Exception('Contact link not found', 404);
		}

		return $link;
	}//end findLink()

	/**
	 * The stored link: the role's when the ref names one, else the person's first.
	 *
	 * @param PersonLinkRef $ref The object, the person and the role or null.
	 *
	 * @return ContactLink|null The link, null when there is none.
	 */
	private function lookup(PersonLinkRef $ref): ?ContactLink {
		if ($ref->role !== null) {
			return $this->links->findByObjectContactAndRole(ref: $ref);
		}

		return $this->links->findByObjectAndContact(objectUuid: $ref->objectUuid, contactUid: $ref->contactUid);
	}//end lookup()

	/**
	 * A date from a payload value, null when empty or unreadable.
	 *
	 * @param mixed $value A `Y-m-d` string, or anything DateTime reads.
	 *
	 * @return DateTime|null The date.
	 */
	private static function dateOrNull(mixed $value): ?DateTime {
		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return null;
		}

		try {
			return new DateTime($text);
		} catch (Throwable) {
			return null;
		}
	}//end dateOrNull()
}//end class
