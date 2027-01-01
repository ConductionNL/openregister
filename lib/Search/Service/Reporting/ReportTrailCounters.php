<?php

/**
 * ReportTrailCounters: the audit trail and search trail counters a report section may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The two trail counters, each optional: a section over a trail whose counter is not wired is refused.
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */
class ReportTrailCounters {
	/**
	 * Constructor.
	 *
	 * @param ReportAuditTrailCounts|null  $auditTrail  Counts a template whose data source is the audit trail.
	 * @param ReportSearchTrailCounts|null $searchTrail Counts a template whose data source is the search trail.
	 */
	public function __construct(
		public readonly ?ReportAuditTrailCounts $auditTrail = null,
		public readonly ?ReportSearchTrailCounts $searchTrail = null,
	) {
	}//end __construct()
}//end class
