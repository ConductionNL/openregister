<?php

/**
 * OpenRegister ReferenceShape
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * Tells whether a schema property definition is a reference to another object.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class ReferenceShape {

	/**
	 * Whether a property is a reference: it has a `$ref`, or is a string with format 'uuid'.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function isReference(mixed $property): bool {
		return isset($property['$ref']) === true
			|| (($property['type'] ?? '') === 'string' && ($property['format'] ?? '') === 'uuid');
	}//end isReference()

	/**
	 * Whether a property is an array whose items are references.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function isReferenceList(mixed $property): bool {
		return is_array($property) === true && ($property['type'] ?? '') === 'array'
			&& $this->isReference(property: ($property['items'] ?? [])) === true;
	}//end isReferenceList()

	/**
	 * The names of the array properties whose items are references, in schema order.
	 *
	 * These are available as `_ref_list.<property>` to a computed expression.
	 *
	 * @param array $properties The schema's property definitions.
	 *
	 * @return list<int|string> The property names.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function referenceListNames(array $properties): array {
		return array_keys(array_filter($properties, fn (mixed $property): bool => $this->isReferenceList(property: $property)));
	}//end referenceListNames()

	/**
	 * The referenced objects' data of one array of references; unreadable references are left out.
	 *
	 * A missing or non-array value gives an empty list, so COUNT is 0 and a SUM over it is 0 as well.
	 *
	 * @param mixed    $values The property's value: the list of references.
	 * @param callable $lookup Reads one reference to the referenced data, [] when unreadable.
	 *
	 * @psalm-param   callable(mixed): array $lookup
	 * @phpstan-param callable(mixed): array $lookup
	 *
	 * @return list<array> The referenced data, in the order of the references.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function resolvedList(mixed $values, callable $lookup): array {
		if (is_array($values) === false) {
			return [];
		}

		$list = [];
		foreach ($values as $value) {
			$found = $lookup($value);
			if ($found !== []) {
				$list[] = $found;
			}
		}

		return $list;
	}//end resolvedList()
}//end class
