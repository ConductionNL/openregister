<?php

/**
 * The periods a report section shows beside the requested one.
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
 * A `years` section shows the years before the period ahead of it; a section that compares
 * shows the previous period and the previous year after it.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionPeriods {
	/**
	 * The block of the period just before the requested one.
	 */
	public const PREVIOUS_PERIOD = 'previous-period';

	/**
	 * The block of the same period one year earlier.
	 */
	public const PREVIOUS_YEAR = 'previous-year';

	/**
	 * A block of a `years` section ahead of the requested period.
	 */
	public const EARLIER_YEAR = 'earlier-year';

	/**
	 * Constructor.
	 *
	 * @param int $mostYears The most years one section may show side by side.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		private readonly int $mostYears = 20,
	) {
	}//end __construct()

	/**
	 * Refuse a `years` that is not a whole number from 1 to the most a section may show.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param int|string           $index   Its position, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `years` is out of range or not a whole number.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertYears(array $section, int|string $index): void {
		if (array_key_exists('years', $section) === false) {
			return;
		}

		$years = $section['years'];
		if (is_int($years) === false || $years < 1 || $years > $this->mostYears) {
			throw new InvalidArgumentException(sprintf('Section %s: `years` MUST be a whole number from 1 to %d', (string)$index, $this->mostYears));
		}
	}//end assertYears()

	/**
	 * The years before the period a `years` section shows ahead of it, oldest first.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The requested period.
	 *
	 * @return array<int, ReportPeriod>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function earlier(array $section, ReportPeriod $period): array {
		if (is_int($section['years'] ?? null) === false) {
			return [];
		}

		return array_slice($period->years(years: $section['years']), 0, -1);
	}//end earlier()

	/**
	 * The periods a section is compared with after the requested one: the previous period, then the previous year.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The requested period.
	 *
	 * @return array<int, ReportPeriod>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function compared(array $section, ReportPeriod $period): array {
		return array_values($this->comparisons(section: $section, period: $period));
	}//end compared()

	/**
	 * The same periods as compared(), each under the name of its comparison.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The requested period.
	 *
	 * @return array<string, ReportPeriod> By `previous-period` and `previous-year`, in that order.
	 *
	 * @spec openspec/changes/report-section-comparison-period/specs/rapportage-bi-export/spec.md#requirement-a-widget-reads-a-report-section-of-a-chosen-comparison-period
	 */
	public function comparisons(array $section, ReportPeriod $period): array {
		$compared = [];
		if (($section['compareWithPreviousPeriod'] ?? false) === true) {
			$compared[self::PREVIOUS_PERIOD] = $period->previousPeriod();
		}

		if (($section['compareWithPreviousYear'] ?? false) === true) {
			$compared[self::PREVIOUS_YEAR] = $period->previousYear();
		}

		return $compared;
	}//end comparisons()

	/**
	 * Whether a grouped section lists only the group keys that dropped out of the period:
	 * `missingFromPeriod` together with `compareWithPreviousPeriod`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-can-list-the-keys-missing-from-the-period
	 */
	public function listsMissingKeys(array $section): bool {
		return ($section['type'] ?? null) === 'grouped'
			&& ($section['missingFromPeriod'] ?? false) === true
			&& ($section['compareWithPreviousPeriod'] ?? false) === true;
	}//end listsMissingKeys()

	/**
	 * The groups of the previous period whose key has no counted object in the period, with their previous value.
	 *
	 * @param array<int, array<string, mixed>> $current  The period's groups, `{key, value}`.
	 * @param array<int, array<string, mixed>> $previous The previous period's groups, `{key, value}`.
	 *
	 * @return array<int, array<string, mixed>> The missing groups, in the previous period's order.
	 *
	 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-can-list-the-keys-missing-from-the-period
	 */
	public function missingFromPeriod(array $current, array $previous): array {
		$present = array_flip(self::countedKeys(groups: $current));

		return array_values(
			array_filter(
				$previous,
				static fn (array $group): bool => self::isCounted(group: $group) === true
					&& isset($present[(string) ($group['key'] ?? '')]) === false
			)
		);
	}//end missingFromPeriod()

	/**
	 * The keys of the groups that counted at least one object.
	 *
	 * @param array<int, array<string, mixed>> $groups The groups, `{key, value}`.
	 *
	 * @return array<int, string>
	 */
	private static function countedKeys(array $groups): array {
		$counted = array_filter($groups, static fn (array $group): bool => self::isCounted(group: $group));

		return array_map(static fn (array $group): string => (string) ($group['key'] ?? ''), array_values($counted));
	}//end countedKeys()

	/**
	 * Whether a group counted at least one object.
	 *
	 * @param array<string, mixed> $group The group, `{key, value}`.
	 *
	 * @return boolean
	 */
	private static function isCounted(array $group): bool {
		return is_numeric($group['value'] ?? null) === true && (float) $group['value'] > 0;
	}//end isCounted()
}//end class
