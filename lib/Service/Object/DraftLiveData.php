<?php

/**
 * DraftLiveData — a live object's own data, as a draft compares against it.
 *
 * A draft stores only the fields whose value differs from the live object; this
 * holds the live data (without `@self`) and works out that delta, and the merged
 * view a draft shows. Split out of DraftService, which keeps the draft store and
 * the visibility rules.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use Symfony\Component\Uid\Uuid;

final class DraftLiveData {

	/**
	 * The object's own data, without metadata.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $live;

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object The live object.
	 */
	public function __construct(private readonly ObjectEntity $object) {
		$data = $object->getObject();
		unset($data['@self']);
		$this->live = $data;
	}//end __construct()

	/**
	 * A new, unsaved draft of the object: its ids, the key and name, and the delta of the changes.
	 *
	 * @param NewDraft $new The draft's name (the key when empty), the changed fields and the user making it.
	 * @param string   $key The validated draft key.
	 *
	 * @return DraftVersion The draft, not yet stored.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	public function newDraft(NewDraft $new, string $key): DraftVersion {
		$now   = new DateTime();
		$draft = $this->objectDraft();
		$draft->setDraftKey($key);
		$draft->setName(trim($new->name));
		if (trim($new->name) === '') {
			$draft->setName($key);
		}

		$draft->setCreatedBy($new->actor);
		$draft->setDelta($this->delta(changes: $new->changes));
		$draft->setCreated($now);
		$draft->setUpdated($now);

		return $draft;
	}//end newDraft()

	/**
	 * A fresh draft tied to the object: a new uuid, the object's ids and the version it starts from.
	 *
	 * @return DraftVersion The draft, without key, name, delta or times.
	 */
	private function objectDraft(): DraftVersion {
		$draft = new DraftVersion();
		$draft->setUuid(Uuid::v4()->toRfc4122());
		$draft->setObjectUuid((string) $this->object->getUuid());
		$draft->setObjectRegister($this->idOrNull(value: $this->object->getRegister()));
		$draft->setObjectSchema($this->idOrNull(value: $this->object->getSchema()));
		$draft->setBaseVersion($this->idOrNull(value: $this->object->getVersion()));

		return $draft;
	}//end objectDraft()

	/**
	 * Apply further changes to a draft: its delta is rebuilt against the live object and its update time set.
	 *
	 * @param DraftVersion         $draft   The draft.
	 * @param array<string, mixed> $changes The changed fields.
	 *
	 * @return void
	 */
	public function revise(DraftVersion $draft, array $changes): void {
		$merged = array_replace(($draft->getDelta() ?? []), $changes);
		$draft->setDelta($this->delta(changes: $merged));
		$draft->setUpdated(new DateTime());
	}//end revise()

	/**
	 * The fields of `changes` whose value differs from the live data.
	 *
	 * Metadata fields (`@...`), `id` and `uuid` never enter a delta.
	 *
	 * @param array<string, mixed> $changes The proposed values.
	 *
	 * @return array<string, mixed> The delta.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	public function delta(array $changes): array
	{
		$delta = [];
		foreach ($changes as $field => $value) {
			$field = (string) $field;
			if (self::isExcludedField(field: $field) === true) {
				continue;
			}

			if (array_key_exists($field, $this->live) === true && $this->live[$field] === $value) {
				continue;
			}

			$delta[$field] = $value;
		}

		return $delta;
	}//end delta()

	/**
	 * Whether a field never enters a delta: empty, metadata (`@...`), `id` or `uuid`.
	 *
	 * @param string $field The field name.
	 *
	 * @return bool
	 */
	private static function isExcludedField(string $field): bool
	{
		return $field === '' || $field[0] === '@' || in_array($field, ['id', 'uuid'], true) === true;
	}//end isExcludedField()

	/**
	 * The live data with a draft's delta laid over it.
	 *
	 * @param array<string, mixed> $delta The draft's delta.
	 *
	 * @return array<string, mixed> The merged data.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
	 */
	public function merged(array $delta): array
	{
		return array_replace($this->live, $delta);
	}//end merged()

	/**
	 * A scalar id as a string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The id.
	 */
	private function idOrNull(mixed $value): ?string {
		if (is_string($value) === true || is_int($value) === true) {
			return (string) $value;
		}

		return null;
	}//end idOrNull()
}//end class
