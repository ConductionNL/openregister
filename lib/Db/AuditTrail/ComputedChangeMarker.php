<?php

/**
 * OpenRegister ComputedChangeMarker
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\AuditTrail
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

namespace OCA\OpenRegister\Db\AuditTrail;

/**
 * Marks the fields of an audit entry that the computed field engine wrote.
 *
 * A stored computed field changes because its sources changed, not because a
 * user typed a value, so the entry names such fields under `computedFields`.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-audit-trail-for-computed-values
 */
final class ComputedChangeMarker {

	/**
	 * The key of the marker in the changed payload.
	 *
	 * @var string
	 */
	public const KEY = 'computedFields';

	/**
	 * Add the names of the changed fields that the engine computed and stored.
	 *
	 * Read-time computed fields are never stored, so they are never listed.
	 *
	 * @param array<string, mixed> $changed    The changed fields of the entry.
	 * @param array<string, mixed> $properties The schema's property definitions.
	 *
	 * @return array<string, mixed> The changed fields, with the marker when any of them was computed.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-audit-trail-for-computed-values
	 */
	public static function mark(array $changed, array $properties): array {
		$names = [];
		foreach ($properties as $name => $property) {
			if (array_key_exists($name, $changed) === true && self::isStoredComputed(property: $property) === true) {
				$names[] = (string)$name;
			}
		}

		if ($names !== []) {
			$changed[self::KEY] = $names;
		}

		return $changed;
	}//end mark()

	/**
	 * Whether a property definition is a computed field whose value is stored.
	 *
	 * @param mixed $property One property definition.
	 *
	 * @return bool True for a computed property that is not evaluated on read.
	 */
	private static function isStoredComputed(mixed $property): bool {
		if (is_array($property) === false || is_array(($property['computed'] ?? null)) === false) {
			return false;
		}

		return (($property['computed']['evaluateOn'] ?? 'save') !== 'read');
	}//end isStoredComputed()
}//end class
