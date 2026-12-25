<?php

/**
 * OpenRegister ReportReadWindow
 *
 * The period and render date a report section reads with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use DateTimeImmutable;

/**
 * The period a report covers and its render date, the same for every section.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportReadWindow {

	/**
	 * Constructor.
	 *
	 * @param ReportPeriod      $period The period the report covers.
	 * @param DateTimeImmutable $today  The render date; `TODAY` is its calendar day.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		public readonly ReportPeriod $period,
		public readonly DateTimeImmutable $today
	) {
	}//end __construct()

	/**
	 * The same window a year earlier, on the same render date.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function previousYear(): self {
		return new self(period: $this->period->previousYear(), today: $this->today);
	}//end previousYear()

	/**
	 * The read scope of one data source in this window.
	 *
	 * @param ReportSectionSource $source The section's data source.
	 *
	 * @return ReportReadScope
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function scopeFor(ReportSectionSource $source): ReportReadScope {
		return new ReportReadScope(source: $source, window: $this);
	}//end scopeFor()
}//end class
