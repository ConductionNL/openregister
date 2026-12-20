<?php

/**
 * The faults in the `fields` part of a relationship-grant declaration.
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
 * Checks the `fields` map of a relationship-grant declaration: which ends it may
 * rename (from, to, type, start, end) and that each names a property.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */
final class RelationshipGrantFieldErrors {

	/**
	 * The faults in a declaration's `fields` value; an absent or empty value has none.
	 *
	 * @param mixed $value The `fields` value.
	 *
	 * @return array<int, string> The faults.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function of(mixed $value): array {
		if ($value === []) {
			return [];
		}

		if (is_array($value) === false || array_is_list($value) === true) {
			return ['`fields` must map from, to, type, start and end to property names'];
		}

		$errors = [];
		foreach ($value as $end => $property) {
			$errors = array_merge($errors, $this->entryErrors(end: (string)$end, property: $property));
		}

		return $errors;
	}//end of()

	/**
	 * The faults in one `fields` entry.
	 *
	 * @param string $end      The end: from, to, type, start or end.
	 * @param mixed  $property The property it is kept in.
	 *
	 * @return array<int, string> The faults.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	private function entryErrors(string $end, mixed $property): array {
		if (array_key_exists($end, RelationshipGrantDeclaration::DEFAULT_FIELDS) === false) {
			return ['`fields.' . $end . '` is not one of from, to, type, start, end'];
		}

		if (is_string($property) === false || trim($property) === '') {
			return ['`fields.' . $end . '` must name a property'];
		}

		return [];
	}//end entryErrors()
}//end class
