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
	 */
	public function isReference(mixed $property): bool {
		return isset($property['$ref']) === true
			|| (($property['type'] ?? '') === 'string' && ($property['format'] ?? '') === 'uuid');
	}//end isReference()

	/**
	 * Resolve array properties whose items are references into lists of the referenced objects' data.
	 *
	 * The result is available as `_ref_list.<property>`; an empty or missing array gives an empty list,
	 * so COUNT is 0 and a SUM over it is 0 as well. Unreadable references are left out of the list.
	 *
	 * @param array    $data       The object data containing reference UUIDs.
	 * @param array    $properties The schema's property definitions.
	 * @param callable $lookup     Reads one reference: (property name, value) to the referenced data, [] when unreadable.
	 *
	 * @return array<int|string, list<array>> Referenced data lists indexed by property name.
	 */
	public function referenceLists(array $data, array $properties, callable $lookup): array {
		$lists = [];
		foreach ($properties as $propertyName => $property) {
			if (is_array($property) === false || ($property['type'] ?? '') !== 'array'
				|| $this->isReference(property: ($property['items'] ?? [])) === false
			) {
				continue;
			}

			$list   = [];
			$values = [];
			if (is_array($data[$propertyName] ?? null) === true) {
				$values = $data[$propertyName];
			}

			foreach ($values as $value) {
				$found = $lookup($propertyName, $value);
				if ($found !== []) {
					$list[] = $found;
				}
			}

			$lists[$propertyName] = $list;
		}

		return $lists;
	}//end referenceLists()
}//end class
