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
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * People on objects: a Nextcloud user or a CardDAV contact linked to an
 * object in a role, for a period, with a note.
 *
 * The write surface the contacts controller uses for both kinds. A contact
 * link is delegated to ContactService, which keeps the vCard in step; a
 * user link to UserLinkWriter, which reads the account. The role is
 * checked against the schema's `linkRoles` when it declares any, and
 * every write ends in an event.
 *
 * @spec openspec/specs/people-on-objects/spec.md
 */
class PersonLinkService implements PersonLinkServiceInterface {

	/**
	 * Writes the user or contact link row.
	 *
	 * @var PersonLinkContactWriter
	 */
	private readonly PersonLinkContactWriter $writer;

	/**
	 * Reads the role, period and note a payload carries.
	 *
	 * @var PersonLinkPayload
	 */
	private readonly PersonLinkPayload $payload;

	/**
	 * @param ContactLinkMapperInterface $links The link rows.
	 * @param PersonLinkTargets $targets The CardDAV side of a contact link and the account side of a user link.
	 * @param SchemaMapperInterface $schemas The schemas, for the role vocabulary.
	 * @param PersonLinkEvents $events Announces what happened to a link.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PersonLinkTargets $targets,
		SchemaMapperInterface $schemas,
		private readonly PersonLinkEvents $events,
	) {
		$this->writer  = new PersonLinkContactWriter(targets: $targets);
		$this->payload = new PersonLinkPayload(schemas: $schemas);
	}//end __construct()

	/**
	 * The people on an object: the links, grouped by role, with the schema's vocabulary.
	 *
	 * @param string $objectUuid The object uuid.
	 * @param int|null $schemaId The object's schema, for the vocabulary.
	 *
	 * @return array<string, mixed> The listing: `results`, `total`, `byRole` and the schema's `roles`.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	#[\Override]
	public function listForObject(string $objectUuid, ?int $schemaId): array {
		$listing = $this->targets->contacts->getContactsForObject($objectUuid);

		return [
			'results' => $listing['results'],
			'total' => $listing['total'],
			'byRole' => $this->groupByRole(rows: $listing['results']),
			'roles' => $this->roleVocabulary(schemaId: $schemaId),
		];
	}//end listForObject()

	/**
	 * Group link rows by role; a row without one goes under `other`.
	 *
	 * @param array<int, array<string, mixed>> $rows The link rows.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The rows per role.
	 */
	private function groupByRole(array $rows): array {
		$byRole = [];
		foreach ($rows as $row) {
			$role = (string)($row['role'] ?? '');
			if ($role === '') {
				$role = 'other';
			}

			$byRole[$role][] = $row;
		}

		return $byRole;
	}//end groupByRole()

	/**
	 * The roles a person can hold on an object of the schema, [] when it declares none.
	 *
	 * @param int|null $schemaId The schema id.
	 *
	 * @return array<int, array{key: string, label: string, description?: string}> The vocabulary.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function roleVocabulary(?int $schemaId): array {
		return $this->payload->roleVocabulary(schemaId: $schemaId);
	}//end roleVocabulary()

	/**
	 * Link a person to an object: a user by `userId`, a contact by `addressbookId` and `contactUri`.
	 *
	 * The same person in the same role updates the row; in another role adds one.
	 *
	 * @param PersonLinkTarget     $target  The object: its uuid, register and schema.
	 * @param array<string, mixed> $payload `userId` or `addressbookId`+`contactUri`, with `role`, `validFrom`, `validUntil`, `note`.
	 *
	 * @return ContactLink The link as stored.
	 *
	 * @throws Exception 400 for a role outside the vocabulary or a payload naming no person, 404 for an unknown user or contact.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	#[\Override]
	public function linkPerson(PersonLinkTarget $target, array $payload): ContactLink {
		$role = $this->payload->roleOf(payload: $payload);
		$this->payload->assertRoleAllowed(schemaId: $target->schemaId, role: $role);

		$link = $this->writer->linkContact(placement: new PersonLinkPlacement(target: $target, role: $role), payload: $payload);

		$link = $this->applyPeriodAndNote(link: $link, payload: $payload);
		$this->events->linked(link: $link);

		return $link;
	}//end linkPerson()

	/**
	 * Change the role, validity or note of a person's link on an object.
	 *
	 * @param PersonLinkChange $change The link (object, person, current role), the schema and the changes.
	 *
	 * @return ContactLink The link as stored.
	 *
	 * @throws Exception 404 when the person has no such link, 400 for a role outside the vocabulary.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
	 */
	#[\Override]
	public function changeLink(PersonLinkChange $change): ContactLink {
		$link = $this->findLink(ref: $change->ref);
		if (array_key_exists('role', $change->changes) === true) {
			$role = $this->payload->roleOf(payload: $change->changes);
			$this->payload->assertRoleAllowed(schemaId: $change->schemaId, role: $role);
			$link = $this->applyRole(link: $link, role: $role);
		}

		$link = $this->applyPeriodAndNote(link: $link, payload: $change->changes);
		$this->events->updated(link: $link);

		return $link;
	}//end changeLink()

	/**
	 * Remove a person from an object: every role, or the one named.
	 *
	 * @param PersonLinkRef $ref The object, the person, and only this role or null for all.
	 *
	 * @return int How many links went.
	 *
	 * @throws Exception 404 when the person has no such link.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-can-be-updated-and-removed-per-role
	 */
	#[\Override]
	public function removeLinks(PersonLinkRef $ref): int {
		$targets = $this->unlinkTargets(ref: $ref);
		if ($targets === []) {
			throw new Exception('Contact link not found', 404);
		}

		foreach ($targets as $link) {
			$this->targets->contacts->unlinkContact(linkId: (int)$link->getId());
			$this->events->unlinked(link: $link);
		}

		return count($targets);
	}//end removeLinks()

	/**
	 * The links an unlink removes: the one in the named role, else all of the person's on the object.
	 *
	 * @param PersonLinkRef $ref The object, the person, and only this role or null for all.
	 *
	 * @return array<int, ContactLink> The links.
	 *
	 * @throws Exception 404 when the named role's link does not exist.
	 */
	private function unlinkTargets(PersonLinkRef $ref): array {
		if ($ref->role !== null) {
			return [$this->findLink(ref: $ref)];
		}

		$contactUid = $ref->contactUid;

		return array_values(
			array_filter(
				$this->links->findByObjectUuid($ref->objectUuid),
				static fn (ContactLink $link): bool => $link->getContactUid() === $contactUid
			)
		);
	}//end unlinkTargets()




	/**
	 * Set validity and note from a payload; a key absent is left alone, null or '' clears.
	 *
	 * @param ContactLink $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ContactLink The stored link, unchanged when the payload carried none of the keys.
	 */
	private function applyPeriodAndNote(ContactLink $link, array $payload): ContactLink {
		if ($this->payload->applyPeriodAndNote(link: $link, payload: $payload) === false) {
			return $link;
		}

		return $this->links->update($link);
	}//end applyPeriodAndNote()



	/**
	 * Move a link to another role; a contact link's vCard follows.
	 *
	 * @param ContactLink $link The link.
	 * @param string|null $role The new role.
	 *
	 * @return ContactLink The stored link.
	 */
	private function applyRole(ContactLink $link, ?string $role): ContactLink {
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
	 */
	private function findLink(PersonLinkRef $ref): ContactLink {
		$objectUuid = $ref->objectUuid;
		$contactUid = $ref->contactUid;
		$role       = $ref->role;
		$link       = null;
		if ($role !== null) {
			$link = $this->links->findByObjectContactAndRole(ref: $ref);
		}

		if ($role === null) {
			$link = $this->links->findByObjectAndContact(objectUuid: $objectUuid, contactUid: $contactUid);
		}

		if ($link === null) {
			throw new Exception('Contact link not found', 404);
		}

		return $link;
	}//end findLink()




}//end class
