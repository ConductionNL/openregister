<?php

/**
 * Shape checks for the name lists and maps of a schema declaration block.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Whether a configured value is a name, a list of names or a map, and the clean names of a list.
 *
 * A declaration block arrives as decoded JSON, so every value may be of any
 * type. These checks answer the shape questions a declaration validator asks
 * of it; the validator keeps the wording of its own faults.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class DeclarationNames {

	/**
	 * Whether the value is a non-empty map (an array that is not a list).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty map.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function isNonEmptyMap(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === false;
	}//end isNonEmptyMap()

	/**
	 * Whether the value is a non-empty list of non-blank strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty name list.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function isNonEmptyNameList(mixed $value): bool {
		return $value !== [] && $this->isNameList(value: $value) === true;
	}//end isNonEmptyNameList()

	/**
	 * Whether the value is a list of non-blank strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a list whose every item is a non-blank string.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function isNameList(mixed $value): bool {
		if (is_array($value) === false || array_is_list($value) === false) {
			return false;
		}

		foreach ($value as $item) {
			if ($this->isName(value: $item) === false) {
				return false;
			}
		}

		return true;
	}//end isNameList()

	/**
	 * Whether the value is a non-blank string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-blank string.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function isName(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isName()

	/**
	 * The trimmed, distinct names of a list; items that are not names are left out.
	 *
	 * @param mixed $value The list.
	 *
	 * @return array<int, string> The names.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function names(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$names = [];
		foreach ($value as $item) {
			if ($this->isName(value: $item) === true) {
				$names[] = trim($item);
			}
		}

		return array_values(array_unique($names));
	}//end names()
}//end class
