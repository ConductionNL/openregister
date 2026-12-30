<?php

/**
 * ContactLinkActions
 *
 * The person links of one object: list, link, create-and-link, change and remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ContactPlacement;
use OCA\OpenRegister\Service\ContactServiceInterface;
use OCA\OpenRegister\Service\PersonLinkChange;
use OCA\OpenRegister\Service\PersonLinkRef;
use OCA\OpenRegister\Service\PersonLinkServiceInterface;
use OCA\OpenRegister\Service\PersonLinkTarget;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Answers the contacts API's link actions for one object, from the request's parameters.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
final class ContactLinkActions {
	/**
	 * Bundle the services.
	 *
	 * @param ContactServiceInterface    $contactService The contact service.
	 * @param PersonLinkServiceInterface $personLinks    The write surface for user and contact links.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function __construct(
		private readonly ContactServiceInterface $contactService,
		private readonly PersonLinkServiceInterface $personLinks,
	) {
	}//end __construct()

	/**
	 * The people linked to an object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The listing.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function listFor(ObjectEntity $object): JSONResponse {
		return new JSONResponse(
			$this->personLinks->listForObject(objectUuid: $object->getUuid(), schemaId: $this->resolveSchemaId(object: $object))
		);
	}//end listFor()

	/**
	 * The objects a contact is linked to.
	 *
	 * @param string $contactUid The contact UID.
	 *
	 * @return array<int|string, mixed> The linked objects.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function objectsOf(string $contactUid): array {
		return $this->contactService->getObjectsForContact($contactUid);
	}//end objectsOf()

	/**
	 * Link the person a payload names, or create the new contact it names and link that.
	 *
	 * A payload naming a person (userId, or addressbookId plus contactUri)
	 * links that person; one naming only a new contact (fullName or
	 * displayName) creates it first. Naming neither, the link service
	 * answers the 400.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return JSONResponse The link or the created contact, 201.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function link(ObjectEntity $object, array $data): JSONResponse {
		$schemaId = $this->resolveSchemaId(object: $object);
		if ($this->namesPerson(data: $data) === false && $this->namesNewContact(data: $data) === true) {
			return $this->createLinked(object: $object, data: $data);
		}

		$link = $this->personLinks->linkPerson(
			target: new PersonLinkTarget(objectUuid: $object->getUuid(), registerId: (int)$object->getRegister(), schemaId: $schemaId),
			payload: $data
		);

		return new JSONResponse($link, 201);
	}//end link()

	/**
	 * Create the contact a create-only payload describes and link it;
	 * a payload naming an existing contact, or no display name, is a 400.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return JSONResponse The link, 201, or the 400.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function createNew(ObjectEntity $object, array $data): JSONResponse {
		if (empty($data['contactUri']) === false) {
			return new JSONResponse(['error' => 'Use POST /contacts to link an existing contact'], 400);
		}

		if (trim((string)($data['displayName'] ?? ($data['fullName'] ?? ''))) === '') {
			return new JSONResponse(['error' => 'displayName is required'], 400);
		}

		return $this->createLinked(object: $object, data: $data);
	}//end createNew()

	/**
	 * Change the editable fields (role, validity, note) of a person's link to the object.
	 *
	 * @param ObjectEntity         $object     The object.
	 * @param string               $contactUid The contact UID.
	 * @param array<string, mixed> $data       The request parameters.
	 * @param string|null          $currentRole The role of the link to change, when the request names one.
	 *
	 * @return JSONResponse The updated link.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function change(ObjectEntity $object, string $contactUid, array $data, ?string $currentRole): JSONResponse {
		return new JSONResponse(
			$this->personLinks->changeLink(
				change: new PersonLinkChange(
					ref: new PersonLinkRef(objectUuid: $object->getUuid(), contactUid: $contactUid, role: $currentRole),
					schemaId: $this->resolveSchemaId(object: $object),
					changes: array_intersect_key($data, array_flip(['role', 'validFrom', 'validUntil', 'note']))
				)
			)
		);
	}//end change()

	/**
	 * Remove a person's links to the object: a numeric id is a legacy link
	 * id limited to this object's links, anything else a contact uid whose
	 * links (one role or all) are removed.
	 *
	 * @param ObjectEntity         $object     The object.
	 * @param string               $contactUid The contact UID, or a numeric link id.
	 * @param string|null          $role       The role whose link to remove, or null for all.
	 *
	 * @return JSONResponse Success, with the number removed for a contact uid.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function remove(ObjectEntity $object, string $contactUid, ?string $role): JSONResponse {
		// An object without a uuid owns no links, and a null uuid would lift the object check.
		$objectUuid = $object->getUuid();
		if ($objectUuid === null || $objectUuid === '') {
			return new JSONResponse(['error' => 'Contact link not found'], 404);
		}

		if (ctype_digit($contactUid) === true) {
			$this->contactService->unlinkContact(linkId: (int)$contactUid, objectUuid: $objectUuid);

			return new JSONResponse(['success' => true]);
		}

		$removed = $this->personLinks->removeLinks(
			ref: new PersonLinkRef(objectUuid: $objectUuid, contactUid: $contactUid, role: $role)
		);

		return new JSONResponse(['success' => true, 'removed' => $removed]);
	}//end remove()

	/**
	 * Create a contact from a payload and link it to the object, with the object's register and schema ids.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $data   The payload.
	 *
	 * @return JSONResponse The created contact's link, 201.
	 */
	private function createLinked(ObjectEntity $object, array $data): JSONResponse {
		$placement = new ContactPlacement(
			objectUuid: $object->getUuid(),
			registerId: (int)$object->getRegister(),
			schemaId: $this->resolveSchemaId(object: $object),
			role: ($data['role'] ?? null)
		);
		$created   = $this->contactService->createAndLinkContact(placement: $placement, data: $data);

		return new JSONResponse($created, 201);
	}//end createLinked()

	/**
	 * Whether a payload names a person to link: a user, or a contact in an address book.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return bool True when it names one.
	 */
	private function namesPerson(array $data): bool {
		if (empty($data['userId']) === false) {
			return true;
		}

		return (empty($data['addressbookId']) === false && empty($data['contactUri']) === false);
	}//end namesPerson()

	/**
	 * Whether a payload names a new contact to create.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return bool True when it carries a full or display name.
	 */
	private function namesNewContact(array $data): bool {
		return (empty($data['fullName']) === false || empty($data['displayName']) === false);
	}//end namesNewContact()

	/**
	 * The object's schema id, or null for a non-numeric schema slug.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return int|null The schema id.
	 */
	private function resolveSchemaId(ObjectEntity $object): ?int {
		$schema = $object->getSchema();
		if ($schema === null || $schema === '' || is_numeric($schema) === false) {
			return null;
		}

		return (int)$schema;
	}//end resolveSchemaId()
}//end class
