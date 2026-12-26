<?php

/**
 * What a DATEDIFF in a calculated metric reads: the source, its filter and
 * the two date fields with their unit (and, for working days, the calendar).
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * A value object: one DATEDIFF over one section's objects.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportDateSpan {
	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $filter The section filter, narrowed to the period.
	 * @param array<string, mixed> $dates  `{later, earlier, unit, calendar?}`.
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly array $filter,
		public readonly array $dates,
	) {
	}//end __construct()
}//end class
