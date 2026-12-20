<?php

/**
 * The group ids a stored setting value names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * Reads a stored JSON list of group ids. Pure: holds no state and has no collaborators.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */
final class StoredGroupIds {

	/**
	 * The group ids a stored setting value names.
	 *
	 * @param string $raw The stored value, a JSON list of group ids.
	 *
	 * @return array<int, string> The non-empty group ids; empty when the value is not a list.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
	 */
	public function parse(string $raw): array {
		$groups = json_decode($raw, true);
		if (is_array($groups) === false) {
			return [];
		}

		return array_values(array_filter($groups, static fn ($group): bool => is_string($group) === true && $group !== ''));
	}//end parse()
}//end class
