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
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * A `years` section shows the years before the period ahead of it; a section that compares
 * shows the previous period and the previous year after it.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ReportSectionPeriods {
	/**
	 * The years before the period a `years` section shows ahead of it, oldest first.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The requested period.
	 *
	 * @return array<int, ReportPeriod>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md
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
	 * @spec openspec/specs/rapportage-bi-export/spec.md
	 */
	public function compared(array $section, ReportPeriod $period): array {
		$compared = [];
		if (($section['compareWithPreviousPeriod'] ?? false) === true) {
			$compared[] = $period->previousPeriod();
		}

		if (($section['compareWithPreviousYear'] ?? false) === true) {
			$compared[] = $period->previousYear();
		}

		return $compared;
	}//end compared()
}//end class
