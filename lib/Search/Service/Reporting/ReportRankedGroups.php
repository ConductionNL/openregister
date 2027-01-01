<?php

/**
 * ReportRankedGroups: counts per key as groups, largest first and then by key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Turns counts per key into a grouped section's groups, largest first and then
 * by key, so a report reads the same on every render.
 */
final class ReportRankedGroups {

	/**
	 * The counts as groups, largest first and then by key.
	 *
	 * @param array<int|string, int> $counts The count per key.
	 *
	 * @return list<array{key: string, value: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function fromCounts(array $counts): array {
		$groups = [];
		foreach ($counts as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		usort(
			$groups,
			static fn (array $left, array $right): int => [$right['value'], $left['key']] <=> [$left['value'], $right['key']]
		);

		return $groups;
	}//end fromCounts()
}//end class
