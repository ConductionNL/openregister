<?php

/**
 * One section of a report template, with where it counts and over which period.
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
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * The section, its resolved source and the period, carried together so a
 * section's reader takes one value instead of three.
 */
final class ReportSectionRun {
	/**
	 * Constructor.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section as the template declares it.
	 * @param ReportPeriod         $period  The period it counts over.
	 */
	public function __construct(
		public readonly ReportSectionSource $source,
		public readonly array $section,
		public readonly ReportPeriod $period,
	) {
	}//end __construct()

	/**
	 * The section's type, `grouped` when it names none.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function type(): string {
		return (string)($this->section['type'] ?? 'grouped');
	}//end type()

	/**
	 * Refuse a section over stored objects that asks for an entry list, which only the audit trail has.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section lists entries.
	 *
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	public function assertCountsObjects(): void {
		if ($this->type() === 'entries') {
			throw new InvalidArgumentException('Only a section over the audit trail can list entries');
		}
	}//end assertCountsObjects()

	/**
	 * The interval of a series section, `month` when it names none.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function interval(): string {
		return strtolower((string)($this->section['interval'] ?? 'month'));
	}//end interval()
}//end class
