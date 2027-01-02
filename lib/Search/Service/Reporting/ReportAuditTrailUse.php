<?php

/**
 * What a report render writes to the audit trail: the reads it made for a template with `logReads: true`.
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
 * The template generator's read log, optional so that a generator without one still renders.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportAuditTrailUse {

	/**
	 * Constructor.
	 *
	 * @param ReportReadLog|null          $reads  Logs the counted objects of a template with `logReads: true`.
	 */
	public function __construct(
		public readonly ?ReportReadLog $reads = null,
	) {
	}//end __construct()
}//end class
