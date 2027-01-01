<?php

/**
 * The fields of a seed object that belong to the administrator, kept when a newer seed arrives.
 *
 * An app ships a seed object (a source, a job) and the administrator then
 * switches it on or changes its schedule. When the app ships a newer version
 * of that seed, the import writes the shipped content over the stored object,
 * and the administrator's choice is gone: an upgrade switched integriq's
 * github-api source off again (integriq#2459). A schema property marked
 * `"x-openregister-administrator-owned": true` is the administrator's: a
 * newer seed refreshes every other field and leaves a stored value of that
 * property as it is. A fresh install still gets the shipped value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

/**
 * Keeps the administrator's values when a newer seed object is written over a stored one.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class AdministratorOwnedFields {

	/**
	 * The schema keyword that marks a property as the administrator's.
	 */
	public const KEYWORD = 'x-openregister-administrator-owned';

	/**
	 * The names of the schema's properties marked as the administrator's.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function names(array $properties): array {
		$names = [];
		foreach ($properties as $name => $property) {
			if (is_array($property) === true && ($property[self::KEYWORD] ?? false) === true) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}//end names()

	/**
	 * The shipped object with the stored values of the administrator's properties put back.
	 *
	 * A property the stored object holds no value for takes the shipped value,
	 * so a field that did not exist before still arrives.
	 *
	 * @param array<string, mixed> $shipped    The object to write.
	 * @param array<string, mixed> $stored     The stored object.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function keep(array $shipped, array $stored, array $properties): array {
		foreach ($this->names(properties: $properties) as $name) {
			if (array_key_exists($name, $stored) === true && $stored[$name] !== null) {
				$shipped[$name] = $stored[$name];
			}
		}

		return $shipped;
	}//end keep()
}//end class
