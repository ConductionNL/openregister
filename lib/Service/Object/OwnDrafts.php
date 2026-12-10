<?php

/**
 * OpenRegister OwnDrafts
 *
 * What a caller outside Core asks about its own draft objects, over the Core
 * classes that do that work.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The drafts port: finding, reading and promoting an owner's draft, and announcing that it left draft.
 *
 * Every method delegates to DraftFinder, DraftStatusPolicy or ObjectEventGate, in
 * the order and with the failure behaviour those classes have.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DraftStatusPolicy's promotion allowance is request-scoped
 * state shared with the save path, and DraftFinder's readers are pure.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */
class OwnDrafts implements ObjectDraftsInterface {

	/**
	 * Finds an owner's drafts.
	 *
	 * @var DraftFinder
	 */
	private readonly DraftFinder $finder;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads objects.
	 * @param IEventDispatcher          $events  Announces that an object left draft.
	 */
	public function __construct(
		ObjectOperationsInterface $objects,
		private readonly IEventDispatcher $events,
	) {
		$this->finder = new DraftFinder(objects: $objects);
	}//end __construct()

	/**
	 * The owner's draft with this id, or null when it is unknown, not a draft, or someone else's.
	 *
	 * @param DraftAddress    $address The destination register and schema and the draft's uuid.
	 * @param DraftOwner|null $owner   The asserted owner; null finds nothing.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	#[\Override]
	public function own(DraftAddress $address, ?DraftOwner $owner): ?ObjectEntity {
		return $this->finder->own(address: $address, owner: $owner);
	}//end own()

	/**
	 * The owner's most recently changed draft in a destination that matches the search.
	 *
	 * @param OwnDraftSearch $search The destination, the owner and the values to match.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	#[\Override]
	public function newest(OwnDraftSearch $search): ?ObjectEntity {
		return $this->finder->newest(search: $search);
	}//end newest()

	/**
	 * A draft as callers get it: id, status, data and when it last changed.
	 *
	 * @param ObjectEntity $draft The draft.
	 *
	 * @return array{id: string, status: string, data: array<string, mixed>, updatedAt: string}
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	#[\Override]
	public function answer(ObjectEntity $draft): array {
		return DraftFinder::answer(draft: $draft);
	}//end answer()

	/**
	 * A draft's stored data, without its id and metadata.
	 *
	 * @param ObjectEntity $draft The draft.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	#[\Override]
	public function dataOf(ObjectEntity $draft): array {
		return DraftFinder::dataOf(object: $draft);
	}//end dataOf()

	/**
	 * Run a write with the one promotion of this draft to active allowed; the allowance is reset afterwards.
	 *
	 * @param string   $uuid  The draft's uuid.
	 * @param callable $write The write; it must not return null.
	 *
	 * @return mixed What the write returned, or null when it did not use the allowance.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
	 */
	#[\Override]
	public function promoteOnce(string $uuid, callable $write): mixed {
		DraftStatusPolicy::allowPromotion(uuid: $uuid);
		try {
			$written = $write();
			if (DraftStatusPolicy::promotionWasUsed(uuid: $uuid) === false) {
				return null;
			}
		} finally {
			DraftStatusPolicy::resetPromotions();
		}

		return $written;
	}//end promoteOnce()

	/**
	 * The properties a validation excuses as not supplied: filled by the server, and for a draft also `required`.
	 *
	 * @param Schema               $schema The destination schema.
	 * @param array<string, mixed> $object The object as validated.
	 * @param bool                 $draft  Whether it is validated as a draft.
	 *
	 * @return array<string, string> Property => why it is excused.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
	 */
	#[\Override]
	public function excusals(Schema $schema, array $object, bool $draft): array {
		$policy  = new DraftStatusPolicy();
		$excused = $policy->serverFilledExcusals(schema: $schema, object: $object);
		if ($draft === true) {
			$excused = array_merge($policy->requiredExcusals(schema: $schema), $excused);
		}

		return $excused;
	}//end excusals()

	/**
	 * Announce that an object left draft: its held creation, then its activation, once.
	 *
	 * @param ObjectEntity      $object     The object, now active.
	 * @param DateTimeImmutable $receivedAt The moment it left draft.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/draft-creation-side-effects/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	#[\Override]
	public function leftDraft(ObjectEntity $object, DateTimeImmutable $receivedAt): void {
		(new ObjectEventGate(events: $this->events))->leftDraft(object: $object, receivedAt: $receivedAt);
	}//end leftDraft()
}//end class
