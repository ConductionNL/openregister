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
	 *
	 * @return int The threshold.
	 *
	 * @throws InvalidArgumentException When the option is not a positive whole number, or the section is not a count.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function threshold(array $section): int {
		if (array_key_exists('minGroupSize', $section) === false) {
			return 0;
		}

		$size = $section['minGroupSize'];
		if (is_int($size) === false || $size < 1) {
			throw new InvalidArgumentException('`minGroupSize` MUST be a whole number of 1 or more.');
		}

		$metric = (string)($section['metric'] ?? 'count');
		if ((string)($section['type'] ?? 'grouped') !== 'grouped' || $metric !== 'count') {
			throw new InvalidArgumentException('`minGroupSize` is only valid on a grouped section that counts.');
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

		$hidden = [];
		foreach ($groups as $index => $group) {
			$value = $group['value'] ?? 0;
			if (is_numeric($value) === true && (float)$value > 0 && (float)$value < $min) {
				$hidden[] = $index;
			}
		}

		if (count($hidden) === 1) {
			$hidden[] = $this->smallestOther(groups: $groups, hidden: $hidden[0]);
		}

		foreach ($hidden as $index) {
			if ($index !== null) {
				$groups[$index]['value']      = '< ' . $min;
				$groups[$index]['suppressed'] = true;
			}
		}

		return $groups;
	}//end apply()

	/**
	 * The position of the smallest non-empty group other than the hidden one.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups.
	 * @param int                              $hidden The hidden group's position.
	 *
	 * @return int|null Its position, null when no other group has a count.
	 */
	private function smallestOther(array $groups, int $hidden): ?int {
		$found = null;
		$least = null;
		foreach ($groups as $index => $group) {
			$value = $group['value'] ?? 0;
			if ($index === $hidden || is_numeric($value) === false || (float)$value <= 0) {
				continue;
			}

			if ($least === null || (float)$value < $least) {
				$least = (float)$value;
				$found = $index;
			}
		}

		return $found;
	}//end smallestOther()
}//end class
