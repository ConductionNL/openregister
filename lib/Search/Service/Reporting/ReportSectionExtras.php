<?php

/**
 * What a report template's sections may draw on beyond the counted rows: the grouped-section helpers and the audit readers.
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
 * The optional section helpers of the template generator, held together so it takes them as one.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSectionExtras {
	/**
	 * Constructor.
	 *
	 * @param ReportGroupedExtras          $grouped    Rolls a grouped section up along its tree, lists its whole vocabulary and
	 *                                                 notes values counted twice; each is optional, and without the roll-up a
	 *                                                 `rollUp` is refused.
	 * @param ReportAuditChainSection|null $auditChain Verifies the audit-trail chain of an `audit-chain` section's objects;
	 *                                                 without it such a section is refused.
	 * @param ReportAuditTrailCounts|null  $auditTrail Counts a template whose data source is the audit trail; without it such a
	 *                                                 template is refused.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		public readonly ReportGroupedExtras $grouped = new ReportGroupedExtras(),
		public readonly ?ReportAuditChainSection $auditChain = null,
		public readonly ?ReportAuditTrailCounts $auditTrail = null,
	) {
	}//end __construct()
}//end class
