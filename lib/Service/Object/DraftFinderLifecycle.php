<?php

/**
 * The draft-version, promotion, excusal and left-draft operations of DraftFinder.
 *
 * Kept in a trait so DraftFinder stays one owner-draft lookup; it reads the finder's
 * $versions, $versionRows and $events properties.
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
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTimeImmutable;
use LogicException;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Draft-version, promotion, excusal and left-draft operations shared into DraftFinder.
 */
trait DraftFinderLifecycle {

	/**
	 * Every draft version of one object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, DraftVersion> The draft versions, as the mapper lists them.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	#[\Override]
	public function draftVersionsOf(string $objectUuid): array {
		return $this->versionRows()->findForObject(objectUuid: $objectUuid);
	}//end draftVersionsOf()

	/**
	 * Store a new draft version of an object, as DraftService::create() does.
	 *
	 * @param ObjectEntity         $object  The live object.
	 * @param string               $key     The draft key, unique per object.
	 * @param string               $name    The display name; the key when blank.
	 * @param array<string, mixed> $changes The changed fields.
	 * @param string               $actor   Who made the draft.
	 *
	 * @return DraftVersion The stored draft version.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	#[\Override]
	public function createDraftVersion(ObjectEntity $object, string $key, string $name, array $changes, string $actor): DraftVersion {
		return $this->draftService()->create(object: $object, new: new NewDraft(key: $key, name: $name, changes: $changes, actor: $actor));
	}//end createDraftVersion()

	/**
	 * The live data with a draft version's changes on top, as DraftService::merged() does.
	 *
	 * @param ObjectEntity $object The live object.
	 * @param DraftVersion $draft  The draft version.
	 *
	 * @return array<string, mixed> The merged data.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	#[\Override]
	public function mergedDraftVersion(ObjectEntity $object, DraftVersion $draft): array {
		return $this->draftService()->merged(object: $object, draft: $draft);
	}//end mergedDraftVersion()

	/**
	 * Delete a draft version through its mapper.
	 *
	 * @param DraftVersion $draft The draft version.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	#[\Override]
	public function deleteDraftVersion(DraftVersion $draft): void {
		$this->versionRows()->delete($draft);
	}//end deleteDraftVersion()

	/**
	 * The draft service, or a refusal when this finder was built without it.
	 *
	 * @return DraftService The service.
	 *
	 * @throws LogicException When the finder was built by hand without the service.
	 */
	private function draftService(): DraftService {
		if ($this->versions === null) {
			throw new LogicException('This draft finder was built without the draft service.');
		}

		return $this->versions;
	}//end draftService()

	/**
	 * The draft-version mapper, or a refusal when this finder was built without it.
	 *
	 * @return DraftVersionMapper The mapper.
	 *
	 * @throws LogicException When the finder was built by hand without the mapper.
	 */
	private function versionRows(): DraftVersionMapper {
		if ($this->versionRows === null) {
			throw new LogicException('This draft finder was built without the draft-version mapper.');
		}

		return $this->versionRows;
	}//end versionRows()

	/**
	 * Run a write with the one promotion of this draft to active allowed; the allowance is reset afterwards.
	 *
	 * @param string   $uuid  The draft's uuid.
	 * @param callable $write The write; it must not return null.
	 *
	 * @return mixed What the write returned, or null when it did not use the allowance.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DraftStatusPolicy's promotion allowance is request-scoped state shared with the save path.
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
	 * @throws LogicException When this finder was built without the event dispatcher.
	 *
	 * @spec openspec/changes/draft-creation-side-effects/specs/object-events/spec.md#requirement-creation-side-effects-must-be-held-for-a-draft-and-run-once-when-it-leaves-draft
	 */
	#[\Override]
	public function leftDraft(ObjectEntity $object, DateTimeImmutable $receivedAt): void {
		if ($this->events === null) {
			throw new LogicException('This draft finder was built without the event dispatcher.');
		}

		(new ObjectEventGate(events: $this->events))->leftDraft(object: $object, receivedAt: $receivedAt);
	}//end leftDraft()
}//end trait
