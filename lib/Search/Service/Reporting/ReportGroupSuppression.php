<?php
/**
 * Hides the figures of small groups in a grouped report section.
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

use InvalidArgumentException;

/**
 * Replaces the count of every group below `minGroupSize` with `< N`, and when
 * exactly one group is hidden hides the smallest other group too, so the
 * hidden count cannot be derived from a total by subtraction.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupSuppression {
	/**
	 * The section's threshold; 0 means no suppression.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string|null          $statusField The status-history field when the section reads one; it has no group size to hide.
	 *
	 * @return int The threshold.
	 *
	 * @throws InvalidArgumentException When the option is not a positive whole number, or the section is not a count.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function threshold(array $section, ?string $statusField=null): int {
		if (array_key_exists('minGroupSize', $section) === false) {
			return 0;
		}

		$size = $section['minGroupSize'];
		if (is_int($size) === false || $size < 1) {
			throw new InvalidArgumentException('`minGroupSize` MUST be a whole number of 1 or more.');
		}

		if ($statusField !== null || $this->countsGroups(section: $section) === false) {
			throw new InvalidArgumentException(
				'`minGroupSize` is only valid on a plain grouped section that counts, not on a pivot, a status history, a series, a total or a metric.'
			);
		}

		return $size;
	}//end threshold()

	/**
	 * The groups with the figures of small groups hidden.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups (`key`, `value`).
	 * @param int                              $min    The threshold; 0 changes nothing.
	 *
	 * @return array<int, array<string, mixed>> The groups, hidden ones with `suppressed` true and a `< N` value.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function apply(array $groups, int $min): array {
		if ($min < 1) {
			return $groups;
		}

		$hidden = $this->belowThreshold(groups: $groups, min: $min);
		if (count($hidden) === 1) {
			$hidden[] = $this->smallestOther(groups: $groups, hidden: $hidden[0]);
		}

		foreach (array_filter($hidden, 'is_int') as $index) {
			$groups[$index]['value']      = '< ' . $min;
			$groups[$index]['suppressed'] = true;
		}

		return $groups;
	}//end apply()

	/**
	 * Whether the section is a grouped section that counts.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 */
	private function countsGroups(array $section): bool {
		$grouped = (string)($section['type'] ?? 'grouped') === 'grouped';
		$plain   = is_string($section['columnBy'] ?? null) === false;

		return $grouped === true && $plain === true && (string)($section['metric'] ?? 'count') === 'count';
	}//end countsGroups()

	/**
	 * The positions of the groups with a count above 0 and below the threshold.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 * @param int                              $min    The threshold.
	 *
	 * @return array<int, int>
	 */
	private function belowThreshold(array $groups, int $min): array {
		$hidden = [];
		foreach ($groups as $index => $group) {
			$count = $this->count(group: $group);
			if ($count > 0 && $count < $min) {
				$hidden[] = $index;
			}
		}

		return $hidden;
	}//end belowThreshold()

	/**
	 * The position of the smallest non-empty group other than the hidden one.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 * @param int                              $hidden The hidden group's position.
	 *
	 * @return int|null Its position, null when no other group has a count.
	 */
	private function smallestOther(array $groups, int $hidden): ?int {
		$counts = [];
		foreach ($groups as $index => $group) {
			if ($index !== $hidden && $this->count(group: $group) > 0) {
				$counts[$index] = $this->count(group: $group);
			}
		}

		if ($counts === []) {
			return null;
		}

		asort($counts);

		return array_key_first($counts);
	}//end smallestOther()

	/**
	 * A group's count, 0 when it has none.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return float
	 */
	private function count(array $group): float {
		$value = ($group['value'] ?? 0);

		if (is_numeric($value) === false) {
			return 0.0;
		}

		return (float)$value;
	}//end count()
}//end class
