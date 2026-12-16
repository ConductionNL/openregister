<?php

/**
 * Discards an owner's draft (decisions 180 and 195).
 *
 * A draft is the destination object in status `draft`. Its owner may throw
 * it away: "start again", or a form whose answers it no longer wants kept.
 * Only a draft passes, and only the asserted owner's (DraftFinder::own), so
 * a sent object or someone else's draft is never removed through here; both
 * read as "not found". The delete is permanent: a discarded draft holds a
 * resident's unsent answers and nothing else refers to it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-discarded-by-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Removes one owner's draft from a destination.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-discarded-by-its-owner
 */
class DraftDiscard {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads and deletes objects.
	 * @param SchemaCatalogInterface    $catalog Resolves the destination register and schema.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly SchemaCatalogInterface $catalog,
	) {

	}//end __construct()

	/**
	 * Discard the owner's draft with this id.
	 *
	 * @param DiscardDraftRequest $request The destination pair (id, uuid, slug or entity), the draft's uuid and the asserted owner.
	 *
	 * @return bool True when the draft was removed; false when it is unknown, not a draft,
	 *              someone else's, its destination does not exist, or the delete failed.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-discarded-by-its-owner
	 */
	public function discard(DiscardDraftRequest $request): bool {
		if ($request->draftId === '') {
			return false;
		}

		$address = $this->address(request: $request);
		if ($address === null) {
			return false;
		}

		$draft = (new DraftFinder(objects: $this->objects))->own(address: $address, owner: $request->owner);
		if ($draft === null) {
			return false;
		}

		return $this->deletePermanently(draft: $draft, address: $address);
	}//end discard()

	/**
	 * Where the draft lives: the destination's register and schema and the draft's uuid.
	 *
	 * @param DiscardDraftRequest $request The discard request.
	 *
	 * @return DraftAddress|null The address; null when the destination register or schema does not resolve.
	 */
	private function address(DiscardDraftRequest $request): ?DraftAddress {
		$destination = $request->destination;
		try {
			$register = $this->register(reference: $destination['register'] ?? null);
			$schema   = $this->schema(reference: $destination['schema'] ?? null);
		} catch (Throwable) {
			return null;
		}

		return new DraftAddress(register: $register, schema: $schema, draftId: $request->draftId);
	}//end address()

	/**
	 * Delete the owner's draft for good.
	 *
	 * RBAC off: a scope-value owner has no Nextcloud user to judge;
	 * DraftFinder::own() was the owner check.
	 *
	 * @param ObjectEntity $draft   The draft, already checked to be the owner's.
	 * @param DraftAddress $address Its register and schema.
	 *
	 * @return bool True when it was removed; false when the delete failed.
	 */
	private function deletePermanently(ObjectEntity $draft, DraftAddress $address): bool {
		try {
			return $this->objects->deleteObject(
				deletion: new ObjectDeletion(
					uuid: (string)$draft->getUuid(),
					target: new ObjectFindTarget(register: $address->register, schema: $address->schema),
					permanent: true
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return false;
		}
	}//end deletePermanently()

	/**
	 * A destination's register.
	 *
	 * @param mixed $reference Id, uuid, slug or entity.
	 *
	 * @return Register The register.
	 */
	private function register(mixed $reference): Register {
		if ($reference instanceof Register) {
			return $reference;
		}

		return $this->catalog->registers()->find((string)$reference, _rbac: false, _multitenancy: false);
	}//end register()

	/**
	 * A destination's schema.
	 *
	 * @param mixed $reference Id, uuid, slug or entity.
	 *
	 * @return Schema The schema.
	 */
	private function schema(mixed $reference): Schema {
		if ($reference instanceof Schema) {
			return $reference;
		}

		return $this->catalog->schemas()->find((string)$reference, _multitenancy: false);
	}//end schema()
}//end class
