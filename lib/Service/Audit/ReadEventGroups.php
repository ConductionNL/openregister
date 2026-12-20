<?php

/**
 * ReadEventGroups - the group ids the read-event setting names
 *
 * The setting `audit.readEventsVisibleTo` is stored as a JSON list of group
 * ids. Both the rule that hides read entries (ReadEventVisibility) and the
 * settings reader that shows the value (AuditSettings) parse it here, so the
 * two cannot disagree on what a stored value means.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * Parses the stored read-event group list.
 */
final class ReadEventGroups {

	/**
	 * The group ids a stored setting value names.
	 *
	 * @param string $raw The stored value, a JSON list of group ids.
	 *
	 * @return array<int, string> The groups; empty when the value is not a list.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-read-entries-are-shown-only-to-the-groups-named-for-them
	 */
	public function fromStored(string $raw): array {
		$groups = json_decode($raw, true);
		if (is_array($groups) === false) {
			return [];
		}

		return array_values(array_filter($groups, static fn ($group): bool => is_string($group) === true && $group !== ''));
	}//end fromStored()
}//end class
