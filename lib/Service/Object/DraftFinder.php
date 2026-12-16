<?php

/**
 * Finds an owner's drafts: one by id, or the newest in a destination (decisions 180 and 195).
 *
 * Both lookups read with RBAC off on purpose and then admit only what
 * DraftOwner::owns() accepts: a draft whose stored owner is exactly the
 * asserted owner. A scope-value owner such as `portal:<subjectRef>` has no
 * Nextcloud user for RBAC to judge, and an administrator's session bypasses
 * RBAC, so the owner comparison here is the check, for everyone alike.
 * Anything else is "not found", which callers answer with one 404.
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
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\IEventDispatcher;
use Throwable;

/**
 * One owner's drafts, by id or by destination.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */
class DraftFinder implements ObjectDraftsInterface {

	/**
	 * How many of one owner's objects in a destination a search reads.
	 *
	 * @var integer
	 */
	public const SEARCH_LIMIT = 50;

	/**
	 * Constructor.
	 *
	 * The draft-version collaborators and the dispatcher are optional so the callers that build a
	 * finder by hand for own() and newest() keep doing so; the container always wires them.
	 *
	 * @param ObjectOperationsInterface $objects     Reads objects.
	 * @param IEventDispatcher|null     $events      Announces that an object left draft; the container
	 *                                               always gives it, a finder built bare only finds.
	 * @param DraftService|null         $versions    Creates and merges draft versions.
	 * @param DraftVersionMapper|null   $versionRows Lists and deletes draft versions.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ?IEventDispatcher $events = null,
		private readonly ?DraftService $versions = null,
		private readonly ?DraftVersionMapper $versionRows = null,
	) {

	}//end __construct()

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
	 * The owner's draft with this id, or null when it is unknown, not a draft, or someone else's.
	 *
	 * @param DraftAddress    $address The destination register and schema and the draft's uuid.
	 * @param DraftOwner|null $owner   The asserted owner; null finds nothing.
	 *
	 * @return ObjectEntity|null The draft.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	#[\Override]
	public function own(DraftAddress $address, ?DraftOwner $owner): ?ObjectEntity {
		if ($owner === null) {
			return null;
		}

		return $this->ownedBy(draft: $this->findDraft(address: $address), owner: $owner);
	}//end own()

	/**
	 * Read a draft by id with RBAC off; a failed read is no draft.
	 *
	 * @param DraftAddress $address The register, the schema and the draft id.
	 *
	 * @return ObjectEntity|null The object, or null when it cannot be read
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private function findDraft(DraftAddress $address): ?ObjectEntity {
		try {
			return $this->objects->find(
				id: $address->draftId,
				options: new ObjectFindOptions(register: $address->register, schema: $address->schema, audit: false),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}
	}//end findDraft()

	/**
	 * The object when the owner owns it, else null.
	 *
	 * @param ObjectEntity|null $draft The object read.
	 * @param DraftOwner        $owner The owner asking.
	 *
	 * @return ObjectEntity|null The owned object
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private function ownedBy(?ObjectEntity $draft, DraftOwner $owner): ?ObjectEntity {
		if ($draft === null || $owner->owns(object: $draft) === false) {
			return null;
		}

		return $draft;
	}//end ownedBy()

	/**
	 * The owner's most recently changed draft in a destination whose data holds each of the search's match values exactly.
	 *
	 * @param OwnDraftSearch $search The destination, the owner and the values to match.
	 *
	 * @return ObjectEntity|null The draft, or null.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	#[\Override]
	public function newest(OwnDraftSearch $search): ?ObjectEntity {
		$found = $this->searchOwnDrafts(search: $search);
		if ($found === null) {
			return null;
		}

		return $this->newestOf(found: $found, search: $search);
	}//end newest()

	/**
	 * List the owner's drafts of a schema, or null when the list cannot be read.
	 *
	 * @param OwnDraftSearch $search The destination and the owner.
	 *
	 * @return array|null The listed objects
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private function searchOwnDrafts(OwnDraftSearch $search): ?array {
		$self = [
			'register' => (string)$search->register->getId(),
			'schema' => (string)$search->schema->getId(),
			'owner' => $search->owner->value(),
		];
		try {
			$found = $this->objects->searchObjects(
				query: [
					'@self' => $self,
					'_limit' => self::SEARCH_LIMIT,
					// A list hides drafts unless asked (decision 201), and this
					// owner has no session for the lens to recognise as "own".
					DraftListLens::PARAMETER => 'true',
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}

		if (is_array($found) === false) {
			return null;
		}

		return $found;
	}//end searchOwnDrafts()

	/**
	 * The most recently changed qualifying draft of a list; the first one wins a tie.
	 *
	 * @param array          $found  The listed objects.
	 * @param OwnDraftSearch $search The owner, and the property values the draft must carry.
	 *
	 * @return ObjectEntity|null The newest draft
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private function newestOf(array $found, OwnDraftSearch $search): ?ObjectEntity {
		$qualifying = array_filter(
			$found,
			fn (mixed $candidate): bool => $this->qualifies(candidate: $candidate, search: $search)
		);

		$newest = null;
		foreach ($qualifying as $candidate) {
			if (self::isNewer(candidate: $candidate, newest: $newest) === true) {
				$newest = $candidate;
			}
		}

		return $newest;
	}//end newestOf()

	/**
	 * Whether a candidate is newer than the newest so far.
	 *
	 * @param ObjectEntity      $candidate The candidate.
	 * @param ObjectEntity|null $newest    The newest so far.
	 *
	 * @return bool True when the candidate replaces it
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private static function isNewer(ObjectEntity $candidate, ?ObjectEntity $newest): bool {
		return $newest === null || self::changedAt(object: $candidate) > self::changedAt(object: $newest);
	}//end isNewer()

	/**
	 * An object's data without its metadata.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The data.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	public static function dataOf(ObjectEntity $object): array {
		$data = [];
		foreach ($object->getObject() as $property => $value) {
			if ($property !== 'id' && $property !== '@self') {
				$data[(string)$property] = $value;
			}
		}

		return $data;
	}//end dataOf()

	/**
	 * A draft as callers get it: id, status, data and when it last changed (for a caller's own retention).
	 *
	 * @param ObjectEntity $draft The draft.
	 *
	 * @return array{id: string, status: string, data: array<string, mixed>, updatedAt: string} The draft.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	public static function answer(ObjectEntity $draft): array {
		$updatedAt = '';
		if (self::changedAt(object: $draft) > 0) {
			$updatedAt = ($draft->getUpdated() ?? $draft->getCreated())->format(DATE_ATOM);
		}

		return [
			'id' => (string)$draft->getUuid(),
			'status' => ObjectEntity::STATUS_DRAFT,
			'data' => self::dataOf(object: $draft),
			'updatedAt' => $updatedAt,
		];
	}//end answer()

	/**
	 * Whether a search hit is the owner's draft and holds every match value.
	 *
	 * @param mixed          $candidate The search hit.
	 * @param OwnDraftSearch $search    The owner, and the property values to hold.
	 *
	 * @return bool True when it qualifies.
	 *
	 * @psalm-assert-if-true ObjectEntity $candidate
	 */
	private function qualifies(mixed $candidate, OwnDraftSearch $search): bool {
		if ($candidate instanceof ObjectEntity === false || $search->owner->owns(object: $candidate) === false) {
			return false;
		}

		return self::carries(data: $candidate->getObject(), match: $search->match);
	}//end qualifies()

	/**
	 * Whether data carries every matched property with exactly the matched value.
	 *
	 * @param array $data  The object data.
	 * @param array $match Property values to carry.
	 *
	 * @return bool True when every value matches
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	private static function carries(array $data, array $match): bool {
		foreach ($match as $property => $value) {
			if (array_key_exists((string)$property, $data) === false || $data[(string)$property] !== $value) {
				return false;
			}
		}

		return true;
	}//end carries()

	/**
	 * The object's last change as a timestamp.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return int Seconds since the epoch; 0 when unknown.
	 */
	private static function changedAt(ObjectEntity $object): int {
		$moment = $object->getUpdated() ?? $object->getCreated();
		if ($moment === null) {
			return 0;
		}

		return $moment->getTimestamp();
	}//end changedAt()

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
	public function draftAnswer(ObjectEntity $draft): array {
		return self::answer(draft: $draft);
	}//end draftAnswer()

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
	public function draftData(ObjectEntity $draft): array {
		return self::dataOf(object: $draft);
	}//end draftData()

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
}//end class
