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

		$size = $this->wholeNumber(value: $section['minGroupSize']);
		$this->assertCounts(section: $section, statusField: $statusField);

		return $size;
	}//end threshold()

	/**
	 * The option as a whole number of 1 or more.
	 *
	 * @param mixed $value The option's value.
	 *
	 * @return int The size.
	 *
	 * @throws InvalidArgumentException When it is not a whole number of 1 or more.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function wholeNumber(mixed $value): int {
		if (is_int($value) === false || $value < 1) {
			throw new InvalidArgumentException('`minGroupSize` MUST be a whole number of 1 or more.');
		}

		return $value;
	}//end wholeNumber()

	/**
	 * Refuse the option on a section kind that has no group size to hide.
	 *
	 * @param array<string, mixed> $section     The section.
	 * @param string|null          $statusField The status-history field when the section reads one.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section cannot honour the option.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function assertCounts(array $section, ?string $statusField): void {
		if ($statusField === null && $this->countsGroups(section: $section) === true) {
			return;
		}

		throw new InvalidArgumentException(
			'`minGroupSize` is only valid on a plain grouped section that counts, not on a pivot, a status history, a series, a total, a metric, '
			. 'or beside `share`, `other` or `currentValue`.'
		);
	}//end assertCounts()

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
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function countsGroups(array $section): bool {
		$grouped = (string)($section['type'] ?? 'grouped') === 'grouped';
		$counts  = (string)($section['metric'] ?? 'count') === 'count';

		return $grouped === true && $counts === true && $this->leaksHiddenCounts(section: $section) === false;
	}//end countsGroups()

	/**
	 * Whether the section carries an option that would give a hidden count back.
	 *
	 * A pivot adds cells and totals, `share` states each group's part of the total, `other` sums the
	 * groups dropped by a limit, and `currentValue` is counted by another reader: none of them hides
	 * small groups, so the option is refused beside them.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function leaksHiddenCounts(array $section): bool {
		$leaky = ['columnBy', 'share', 'other', 'currentValue'];

		$set = array_filter($leaky, static fn (string $option): bool => isset($section[$option]) === true && $section[$option] !== false);

		return $set !== [];
	}//end leaksHiddenCounts()

	/**
	 * The positions of the groups with a count above 0 and below the threshold.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 * @param int                              $min    The threshold.
	 *
	 * @return array<int, int>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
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
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function smallestOther(array $groups, int $hidden): ?int {
		$counts = array_filter(array_map(fn (array $group): float => $this->count(group: $group), $groups), static fn (float $count): bool => $count > 0);
		unset($counts[$hidden]);
		asort($counts);

		return array_key_first($counts);
	}//end smallestOther()

	/**
	 * A group's count, 0 when it has none.
	 *
	 * @param array<string, mixed> $group The group.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function count(array $group): float {
		$value = ($group['value'] ?? 0);

		if (is_numeric($value) === false) {
			return 0.0;
		}

		return (float)$value;
	}//end count()
}//end class
