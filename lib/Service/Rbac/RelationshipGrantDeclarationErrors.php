<?php

/**
 * Why a relationship grants declaration is refused.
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
 * Reads a relationship grants declaration and names every way it is malformed.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class RelationshipGrantDeclarationErrors {

	/**
	 * Every reason the block cannot be honoured; empty when it can.
	 *
	 * @param mixed $block The configured block.
	 *
	 * @return array<int, string> The faults, in a stable order.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function of(mixed $block): array {
		if (is_array($block) === false || array_is_list($block) === true) {
			return ['the declaration must be an object'];
		}

		return array_merge(
			$this->typeErrors(value: ($block['types'] ?? null)),
			$this->roleErrors(block: $block),
			$this->fieldErrors(value: ($block['fields'] ?? []))
		);
	}//end of()

	/**
	 * The faults of the party roles: `actsAs` and, when given, `recordRoles`.
	 *
	 * @param array<string, mixed> $block The configured block.
	 *
	 * @return array<int, string> The faults.
	 */
	private function roleErrors(array $block): array {
		$errors = [];
		if ($this->isNonEmptyNameList(value: ($block['actsAs'] ?? null)) === false) {
			$errors[] = '`actsAs` must be a non-empty list of the party roles through which a user acts for a party';
		}

		if (array_key_exists('recordRoles', $block) === true && $this->isNameList(value: $block['recordRoles']) === false) {
			$errors[] = '`recordRoles` must be a list of party roles';
		}

		return $errors;
	}//end roleErrors()

	/**
	 * The faults of the type map.
	 *
	 * @param mixed $value The `types` value.
	 *
	 * @return array<int, string> The faults.
	 */
	private function typeErrors(mixed $value): array {
		if ($this->isNonEmptyMap(value: $value) === false) {
			return ['`types` must map each relationship type to the verbs it grants'];
		}

		$errors = [];
		foreach ($value as $type => $verbs) {
			$errors = array_merge($errors, $this->typeEntryErrors(type: (string)$type, verbs: $verbs));
		}

		return $errors;
	}//end typeErrors()

	/**
	 * The faults of one relationship type and its verbs.
	 *
	 * @param string $type  The relationship type.
	 * @param mixed  $verbs The verbs it grants.
	 *
	 * @return array<int, string> The faults.
	 */
	private function typeEntryErrors(string $type, mixed $verbs): array {
		if (trim($type) === '' || $this->isNonEmptyNameList(value: $verbs) === false) {
			return ['`types.' . $type . '` must be a non-empty list of verbs'];
		}

		$refused = array_values(array_intersect(array_unique(array_map('trim', $verbs)), RelationshipGrantDeclaration::REFUSED_VERBS));
		if ($refused === []) {
			return [];
		}

		return ['`types.' . $type . '` may not include ' . implode(', ', $refused) . ': a relationship is not a route to administration'];
	}//end typeEntryErrors()

	/**
	 * The faults of the field map.
	 *
	 * @param mixed $value The `fields` value.
	 *
	 * @return array<int, string> The faults.
	 */
	private function fieldErrors(mixed $value): array {
		if ($value !== [] && $this->isNonEmptyMap(value: $value) === false) {
			return ['`fields` must map from, to, type, start and end to property names'];
		}

		$errors = [];
		foreach ($value as $end => $property) {
			$errors = array_merge($errors, $this->fieldEntryErrors(end: (string)$end, property: $property));
		}

		return $errors;
	}//end fieldErrors()

	/**
	 * The faults of one field: it must be a known end naming a property.
	 *
	 * @param string $end      The end: from, to, type, start or end.
	 * @param mixed  $property The property it is kept in.
	 *
	 * @return array<int, string> The faults.
	 */
	private function fieldEntryErrors(string $end, mixed $property): array {
		if (array_key_exists($end, RelationshipGrantDeclaration::DEFAULT_FIELDS) === false) {
			return ['`fields.' . $end . '` is not one of from, to, type, start, end'];
		}

		if ($this->isName(value: $property) === false) {
			return ['`fields.' . $end . '` must name a property'];
		}

		return [];
	}//end fieldEntryErrors()

	/**
	 * Whether the value is a non-empty map (an array that is not a list).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty map.
	 */
	private function isNonEmptyMap(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === false;
	}//end isNonEmptyMap()

	/**
	 * Whether the value is a non-empty list of non-blank strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty name list.
	 */
	private function isNonEmptyNameList(mixed $value): bool {
		return $value !== [] && $this->isNameList(value: $value) === true;
	}//end isNonEmptyNameList()

	/**
	 * Whether the value is a list of non-blank strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a list whose every item is a non-blank string.
	 */
	private function isNameList(mixed $value): bool {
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
	 */
	private function isName(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isName()
}//end class
