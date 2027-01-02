<?php

/**
 * OpenRegister report data sources over the platform's trails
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * The data of a section whose template reads a trail (the audit trail or the search trail) or the NL GOV rule results.
 *
 * Each counter is optional; a template over a trail whose counter is not wired is refused.
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */
class ReportTrailSources {
	/**
	 * Constructor.
	 *
	 * @param ReportAuditTrailCounts|null  $auditTrail  Counts a template whose data source is the audit trail.
	 * @param ReportSearchTrailCounts|null $searchTrail Counts a template whose data source is the search trail.
	 * @param ReportApiConformanceCounts|null $apiConformance Counts a template whose data source is the NL GOV rule results.
	 */
	public function __construct(
		private readonly ?ReportAuditTrailCounts $auditTrail = null,
		private readonly ?ReportSearchTrailCounts $searchTrail = null,
		private readonly ?ReportApiConformanceCounts $apiConformance = null,
	) {
	}//end __construct()

	/**
	 * The section's data from the trail its source names.
	 *
	 * @param ReportSectionRun $run The section, its source and its period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the source's trail has no counter here.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function data(ReportSectionRun $run): array {
		$data = match ($run->source->type) {
			'auditTrail' => $this->auditTrail?->data(run: $run),
			'searchTrail' => $this->searchTrail?->data(run: $run),
			'apiConformance' => $this->apiConformance?->data(run: $run),
			default => null,
		};

		return ($data ?? throw new InvalidArgumentException(
			sprintf('The %s is not available as a report data source here', $this->label(type: $run->source->type))
		));
	}//end data()

	/**
	 * The trail's name in a message.
	 *
	 * @param string $type The source type.
	 *
	 * @return string
	 */
	private function label(string $type): string {
		return match ($type) {
			'searchTrail' => 'search trail',
			'auditTrail' => 'audit trail',
			'apiConformance' => 'API conformance results',
			default => $type,
		};
	}//end label()
}//end class
