<?php

/**
 * The periods a report section shows besides the requested one.
 *
 * A section with `years: N` is preceded by the same days in the N - 1 years
 * before, oldest first. One with `compareWithPreviousPeriod` is followed by
 * the period of the same length just before it, and one with
 * `compareWithPreviousYear` by the period one year earlier, in that order.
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
 * Works out the earlier and the compared periods of one section.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportSectionPeriods {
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
	 * The years before the period a `years` section shows ahead of it, oldest first.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod $period The requested period.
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
	 * @param ReportPeriod $period The requested period.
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
}//end class
