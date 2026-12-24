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
	 * @var PersonLinkRoles The role vocabulary and its check.
	 */
	private readonly PersonLinkRoles $roles;

	/**
	 * @var PersonLinkContactWriter Writes the user or contact link.
	 */
	private readonly PersonLinkContactWriter $writer;

	/**
	 * @var PersonLinkChanges Finds and changes the links.
	 */
	private readonly PersonLinkChanges $changes;

	/**
	 * @param ContactLinkMapperInterface $links The link rows.
	 * @param PersonLinkTargets $targets The CardDAV side of a contact link and the account side of a user link.
	 * @param SchemaMapperInterface $schemas The schemas, for the role vocabulary.
	 * @param PersonLinkEvents $events Announces what happened to a link.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PersonLinkTargets $targets,
		private readonly SchemaMapperInterface $schemas,
		private readonly PersonLinkEvents $events,
	) {
		$this->roles  = new PersonLinkRoles(schemas: $schemas);
		$this->writer = new PersonLinkContactWriter(targets: $targets);
		$this->changes = new PersonLinkChanges(links: $links, targets: $targets);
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
		return $this->roles->vocabulary(schemaId: $schemaId);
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
		$role = $this->roles->roleOf(payload: $payload);
		$this->roles->assertAllowed(schemaId: $target->schemaId, role: $role);

		$link = $this->writer->write(placement: $this->roles->placement(target: $target, payload: $payload), payload: $payload);

		$link = $this->changes->applyPeriodAndNote(link: $link, payload: $payload);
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
		$link = $this->changes->findLink(ref: $change->ref);
		if (array_key_exists('role', $change->changes) === true) {
			$role = $this->roles->roleOf(payload: $change->changes);
			$this->roles->assertAllowed(schemaId: $change->schemaId, role: $role);
			$link = $this->changes->applyRole(link: $link, role: $role);
		}

		$link = $this->changes->applyPeriodAndNote(link: $link, payload: $change->changes);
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
		$targets = $this->changes->unlinkTargets(ref: $ref);

		foreach ($targets as $link) {
			$this->targets->contacts->unlinkContact(linkId: (int)$link->getId());
			$this->events->unlinked(link: $link);
		}

		return count($targets);
	}//end removeLinks()

}//end class
