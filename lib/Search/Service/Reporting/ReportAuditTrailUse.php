<?php

/**
 * What a report render does with the audit trail: count it as a data source, and log the reads it made.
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
 * The template generator's two optional audit-trail collaborators, injected together.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportAuditTrailUse {

	/**
	 * Constructor.
	 *
	 * @param ReportAuditTrailCounts|null $counts Counts a template whose data source is the audit trail; without it such a template is refused.
	 * @param ReportReadLog|null          $reads  Logs the counted objects of a template with `logReads: true`.
	 */
	public function __construct(
		public readonly ?ReportAuditTrailCounts $counts = null,
		public readonly ?ReportReadLog $reads = null,
	) {
	}//end __construct()
}//end class
