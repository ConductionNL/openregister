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
		$this->assertShareable(section: $section, share: $share);
		if (is_string($section['emptyLabel'] ?? null) === true) {
			$groups = $this->named(groups: $groups, label: $section['emptyLabel']);
		}

		if ($share === false) {
			return $groups;
		}

		return $this->withShares(groups: $groups);
	}//end apply()

	/**
	 * Refuse a share of a metric other than count.
	 *
	 * @param array<string, mixed> $section The grouped section.
	 * @param bool                 $share   Whether the section asks a share.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `share` is asked of a metric other than count.
	 */
	private function assertShareable(array $section, bool $share): void {
		if ($share === true && (string)($section['metric'] ?? 'count') !== 'count') {
			throw new InvalidArgumentException(sprintf('Section "%s": share is only given for a count', (string)($section['key'] ?? '')));
		}
	}//end assertShareable()

	/**
	 * The groups, each with its value over the total of all groups.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function withShares(array $groups): array {
		$total = array_sum(array_map(static fn (array $group): float => (float)($group['value'] ?? 0), $groups));
		foreach ($groups as $index => $group) {
			$groups[$index]['share'] = 0.0;
			if ($total > 0) {
				$groups[$index]['share'] = round(((float)($group['value'] ?? 0) / $total), 4);
			}
		}

		return $groups;
	}//end withShares()

	/**
	 * The groups with every group without a key merged into one under the label.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 * @param string                           $label  The label of the empty group.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function named(array $groups, string $label): array {
		$kept = array_values(array_filter($groups, fn (array $group): bool => $this->hasKey(group: $group)));
		$empty = array_filter($groups, fn (array $group): bool => $this->hasKey(group: $group) === false);
		if ($empty !== []) {
			$kept[] = ['key' => $label, 'value' => array_sum(array_map(static fn (array $group): mixed => ($group['value'] ?? 0), $empty))];
		}

		return $kept;
	}//end named()

	/**
	 * Whether a group has a key that is not empty.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return bool
	 */
	private function hasKey(array $group): bool {
		$key = ($group['key'] ?? null);

		return $key !== null && trim((string)$key) !== '';
	}//end hasKey()
}//end class
