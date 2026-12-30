<?php

/**
 * The empty group and the share per group of a grouped section.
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
 * @spec openspec/changes/grouped-empty-label-and-share/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Names the group of objects without a value (`emptyLabel`) and gives every group
 * its share of the section (`share: true`, count sections only).
 *
 * @spec openspec/changes/grouped-empty-label-and-share/specs/rapportage-bi-export/spec.md
 */
final class ReportGroupShares {
	/**
	 * The groups with the empty group named and the shares added, as the section asks.
	 *
	 * @param array<int, array<string, mixed>> $groups  `[{key, value}]`, as the runner gives them.
	 * @param array<string, mixed>             $section The grouped section.
	 *
	 * @return array<int, array<string, mixed>> The same groups, the empty ones merged under `emptyLabel` and each with a `share` when asked.
	 *
	 * @throws InvalidArgumentException When `share` is asked of a metric other than count.
	 *
	 * @spec openspec/changes/grouped-empty-label-and-share/specs/rapportage-bi-export/spec.md
	 */
	public function apply(array $groups, array $section): array {
		$share = (($section['share'] ?? false) === true);
		if ($share === true && (string)($section['metric'] ?? 'count') !== 'count') {
			throw new InvalidArgumentException(sprintf('Section "%s": share is only given for a count', (string)($section['key'] ?? '')));
		}

		if (is_string($section['emptyLabel'] ?? null) === true) {
			$groups = $this->named(groups: $groups, label: $section['emptyLabel']);
		}

		if ($share === false) {
			return $groups;
		}

		$total = array_sum(array_map(static fn (array $group): float => (float)($group['value'] ?? 0), $groups));
		foreach ($groups as $index => $group) {
			$groups[$index]['share'] = 0.0;
			if ($total > 0) {
				$groups[$index]['share'] = round(((float)($group['value'] ?? 0) / $total), 4);
			}
		}

		return $groups;
	}//end apply()

	/**
	 * The groups with every group without a key merged into one under the label.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 * @param string                           $label  The label of the empty group.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function named(array $groups, string $label): array {
		$kept = [];
		$empty = null;
		foreach ($groups as $group) {
			$key = ($group['key'] ?? null);
			if ($key !== null && trim((string)$key) !== '') {
				$kept[] = $group;
				continue;
			}

			$empty = ['key' => $label, 'value' => (($empty['value'] ?? 0) + ($group['value'] ?? 0))];
		}

		if ($empty !== null) {
			$kept[] = $empty;
		}

		return $kept;
	}//end named()
}//end class
