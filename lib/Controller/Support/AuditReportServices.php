<?php

/**
 * OpenRegister AuditReportController services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Audit\AuditReport;
use OCA\OpenRegister\Service\Audit\AuditReportFile;
use Psr\Log\LoggerInterface;

/**
 * The report collaborators of AuditReportController, wired by DI autowiring.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
final class AuditReportServices {
	/**
	 * Bundle the services.
	 *
	 * @param RegisterMapperInterface $registers Resolves a register slug or id.
	 * @param AuditReport             $report    Builds the report.
	 * @param AuditReportFile         $file      Writes it.
	 * @param LoggerInterface         $logger    Logs a failed report.
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registers,
		public readonly AuditReport $report,
		public readonly AuditReportFile $file,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
