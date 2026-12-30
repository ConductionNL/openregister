<?php

/**
 * The report data sources that are not stored objects: the audit trail and the hardening controls.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Reads a section whose source is the audit trail or the hardening controls; each reader is optional.
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */
final class ReportSourceReaders {

	/**
	 * Bundle the readers.
	 *
	 * @param ReportAuditTrailCounts|null        $auditTrail        Counts a template whose data source is the audit trail.
	 * @param ReportHardeningControlsSource|null $hardeningControls Lists or counts the hardening controls.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function __construct(
		public readonly ?ReportAuditTrailCounts $auditTrail = null,
		public readonly ?ReportHardeningControlsSource $hardeningControls = null,
	) {
	}//end __construct()

	/**
	 * Whether this source is one of these readers' rather than stored objects.
	 *
	 * @param string $type The section's data source type.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function reads(string $type): bool {
		return in_array(needle: $type, haystack: ['auditTrail', 'hardeningControls'], strict: true);
	}//end reads()

	/**
	 * The section's data from the reader its source names.
	 *
	 * @param ReportSectionRun $run The section, its source and the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When nothing is wired for the source.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function data(ReportSectionRun $run): array {
		if ($run->source->type === 'hardeningControls') {
			return ($this->hardeningControls?->data(run: $run)
				?? throw new InvalidArgumentException('The hardening controls are not available as a report data source here'));
		}

		return ($this->auditTrail?->data(run: $run) ?? throw new InvalidArgumentException('The audit trail is not available as a report data source here'));
	}//end data()
}//end class
