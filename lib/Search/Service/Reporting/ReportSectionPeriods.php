<?php

/**
 * The periods a report section shows around the requested one.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The earlier years a `years` section shows ahead of the requested period, and the periods a section compares it with.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */
final class ReportSectionPeriods {
	/**
	 * Constructor.
	 *
	 * @param ReportPeriod $period The requested period.
	 */
	public function __construct(
		private readonly ReportPeriod $period,
	) {
	}//end __construct()

	/**
	 * The years before the period that a `years` section shows ahead of it, oldest first.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, ReportPeriod>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public function earlier(array $section): array {
		if (is_int($section['years'] ?? null) === false) {
			return [];
		}

		return array_slice($this->period->years(years: $section['years']), 0, -1);
	}//end earlier()

	/**
	 * The periods a section compares the requested one with, after it: the previous period, then the previous year.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<int, ReportPeriod>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 */
	public function compared(array $section): array {
		$compared = [];
		if (($section['compareWithPreviousPeriod'] ?? false) === true) {
			$compared[] = $this->period->previousPeriod();
		}

		if (($section['compareWithPreviousYear'] ?? false) === true) {
			$compared[] = $this->period->previousYear();
		}

		return $compared;
	}//end compared()
}//end class
