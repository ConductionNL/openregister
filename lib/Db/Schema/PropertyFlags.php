<?php

/**
 * PropertyFlags: the schema properties that carry a boolean annotation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Schema;

/**
 * Finds the properties of a schema that set a flag annotation to exactly `true`,
 * such as `x-openregister-encrypted` or `x-openregister-personal`.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class PropertyFlags {

	/**
	 * The names of the properties whose `$flag` is exactly `true`, in schema order.
	 *
	 * A property whose configuration is not an array, or whose flag is truthy but
	 * not `true`, does not count.
	 *
	 * @param array|null $properties The schema's properties, keyed by name.
	 * @param string     $flag       The annotation key, for example `x-openregister-personal`.
	 *
	 * @return array<int, string> The flagged property names.
	 */
	public function names(?array $properties, string $flag): array {
		$result = [];

		foreach (($properties ?? []) as $propertyName => $propertyConfig) {
			if (is_array($propertyConfig) === true && ($propertyConfig[$flag] ?? null) === true) {
				$result[] = (string)$propertyName;
			}
		}

		return $result;
	}//end names()
}//end class
