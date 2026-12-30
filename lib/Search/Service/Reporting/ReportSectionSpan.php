<?php

/**
 * Where one report section counts and over which period: its source and the period.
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
 * The source and the period one report section is counted over.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionSpan {
	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource $source Where the section counts.
	 * @param ReportPeriod        $period The period.
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly ReportPeriod $period,
	) {
	}//end __construct()

	/**
	 * The source filter narrowed to the period on the source's date field.
	 *
	 * @return array<string, mixed> The narrowed filter.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function narrowedFilter(): array {
		return $this->period->narrow(filter: $this->source->filter, field: $this->source->dateField, cumulative: $this->source->cumulative);
	}//end narrowedFilter()
}//end class
