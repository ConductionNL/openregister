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

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * One owner's drafts, by id or by destination.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
 */
class DraftFinder implements ObjectDraftsInterface {

	use DraftFinderLifecycle;
	use DraftFinderLookup;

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
}//end class
