<?php

/**
 * OpenRegister ObjectTreeNodes
 *
 * Renders one node of the object tree: its uuid, its name and the properties asked for; holds no state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Renders one node of the object tree; split from ObjectTreeService, which builds it. Holds no state.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectTreeNodes {
	/**
	 * One node with the walk's fields and name property, placed as the root (level 0, no parent).
	 *
	 * A node below or above the root has its `level` (negative above, positive
	 * below) and `parent` uuid set by the walk that reached it.
	 *
	 * @param ObjectEntity|string  $object The object, or its uuid when not loaded.
	 * @param array<string, mixed> $walk   The walk.
	 *
	 * @return array<string, mixed>
	 */
	public function walkNode(ObjectEntity|string $object, array $walk): array {
		$loaded = null;
		$uuid   = $object;
		if ($object instanceof ObjectEntity) {
			$loaded = $object;
			$uuid   = (string)$object->getUuid();
		}

		return [
			'uuid' => $uuid,
			'name' => $this->nameOf(object: $object, nameProperty: ($walk['nameProperty'] ?? null)),
			'level' => 0,
			'parent' => null,
			'properties' => $this->propertiesOf(data: ($loaded?->getObject() ?? []), fields: $walk['fields']),
		];
	}//end walkNode()

	/**
	 * Whether any of the objects has no name of its own, so its node is called by the declared party name property.
	 *
	 * @param array<string, ObjectEntity> $objects Uuid => object.
	 *
	 * @return bool True when at least one object has no own name.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-an-objects-tree-along-its-declared-parent-property-can-be-read-req-otr-001
	 */
	public function anyUnnamed(array $objects): bool {
		foreach ($objects as $object) {
			if ($this->ownName(object: $object) === null) {
				return true;
			}
		}

		return false;
	}//end anyUnnamed()

	/**
	 * The object's own name, null when it has none (empty, or only its uuid).
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The own name.
	 */
	private function ownName(ObjectEntity $object): ?string {
		$own = $object->getName();
		if (is_string($own) === true && $own !== '' && $own !== (string)$object->getUuid()) {
			return $own;
		}

		return null;
	}//end ownName()

	/**
	 * A node's name: the object's own, else the value of the declared party name property, else its uuid.
	 *
	 * An object whose schema names no name field is called by its uuid; for a
	 * party, the declaration says which property holds its name
	 * (`x-openregister-party.nameProperty`), so a tree of organisations shows
	 * their names rather than a column of uuids.
	 *
	 * @param ObjectEntity|string $object       The object, or only its uuid when it did not load.
	 * @param string|null         $nameProperty The declared party name property.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-an-objects-tree-along-its-declared-parent-property-can-be-read-req-otr-001
	 */
	private function nameOf(ObjectEntity|string $object, ?string $nameProperty): string {
		if (is_string($object) === true) {
			return $object;
		}

		return ($this->ownName(object: $object) ?? $this->declaredName(loaded: $object, nameProperty: $nameProperty) ?? (string)$object->getUuid());
	}//end nameOf()

	/**
	 * The non-blank value of the schema's declared name property, or null.
	 *
	 * @param ObjectEntity $loaded       The object.
	 * @param string|null  $nameProperty The declared name property, if any.
	 *
	 * @return string|null
	 */
	private function declaredName(ObjectEntity $loaded, ?string $nameProperty): ?string {
		if ($nameProperty === null) {
			return null;
		}

		return $this->nonBlankString(value: ($loaded->getObject()[$nameProperty] ?? null));
	}//end declaredName()

	/**
	 * The value when it is a non-blank string, otherwise null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function nonBlankString(mixed $value): ?string {
		if (is_string($value) === true && trim($value) !== '') {
			return $value;
		}

		return null;
	}//end nonBlankString()

	/**
	 * The properties a node carries: each field asked for, null where the object has none.
	 *
	 * @param array<string, mixed> $data   The object's data as the caller may read it.
	 * @param string[]             $fields Properties to copy.
	 *
	 * @return array<string, mixed> The properties.
	 */
	private function propertiesOf(array $data, array $fields): array {
		$properties = [];
		foreach ($fields as $field) {
			$properties[$field] = ($data[$field] ?? null);
		}

		return $properties;
	}//end propertiesOf()
}//end class
