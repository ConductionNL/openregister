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
	 * One node with the walk's fields and name property.
	 *
	 * @param ObjectEntity|string  $object The object, or its uuid when not loaded.
	 * @param array<string, mixed> $walk   The walk.
	 *
	 * @return array<string, mixed>
	 */
	public function walkNode(ObjectEntity|string $object, array $walk): array {
		return $this->node(object: $object, fields: $walk['fields'], nameProperty: ($walk['nameProperty'] ?? null));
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
	 * One node of the answer, placed as the root (level 0, no parent).
	 *
	 * A node below or above the root has its `level` (negative above, positive
	 * below) and `parent` uuid set by the walk that reached it.
	 *
	 * @param ObjectEntity|string $object       The object as the caller may read it, or only its uuid when it did not load.
	 * @param string[]            $fields       Properties to copy.
	 * @param string|null         $nameProperty The property the party declaration names its parties by, if any.
	 *
	 * @return array<string, mixed> The node.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-an-objects-tree-along-its-declared-parent-property-can-be-read-req-otr-001
	 */
	private function node(ObjectEntity|string $object, array $fields, ?string $nameProperty = null): array {
		$loaded = null;
		$uuid   = $object;
		if ($object instanceof ObjectEntity) {
			$loaded = $object;
			$uuid   = (string)$object->getUuid();
		}

		return [
			'uuid' => $uuid,
			'name' => $this->nameOf(loaded: $loaded, uuid: $uuid, nameProperty: $nameProperty),
			'level' => 0,
			'parent' => null,
			'properties' => $this->propertiesOf(data: ($loaded?->getObject() ?? []), fields: $fields),
		];
	}//end node()

	/**
	 * A node's name: the object's own, else the value of the declared party name property, else its uuid.
	 *
	 * An object whose schema names no name field is called by its uuid; for a
	 * party, the declaration says which property holds its name
	 * (`x-openregister-party.nameProperty`), so a tree of organisations shows
	 * their names rather than a column of uuids.
	 *
	 * @param ObjectEntity|null $loaded       The object, null when it did not load.
	 * @param string            $uuid         Its uuid.
	 * @param string|null       $nameProperty The declared party name property.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#requirement-an-objects-tree-along-its-declared-parent-property-can-be-read-req-otr-001
	 */
	private function nameOf(?ObjectEntity $loaded, string $uuid, ?string $nameProperty): string {
		if ($loaded === null) {
			return $uuid;
		}

		return ($this->ownName(object: $loaded) ?? $this->declaredName(loaded: $loaded, nameProperty: $nameProperty) ?? $uuid);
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

		$declared = ($loaded->getObject()[$nameProperty] ?? null);
		if (is_string($declared) === true && trim($declared) !== '') {
			return $declared;
		}

		return null;
	}//end declaredName()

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
