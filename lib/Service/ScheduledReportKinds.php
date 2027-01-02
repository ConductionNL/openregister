<?php

/**
 * OpenRegister Scheduled report kinds
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthReportInterface;
use OCA\OpenRegister\Kernel\Contracts\ScheduledTemplateReportInterface;

/**
 * The report kinds a schedule may run besides a plain export, each optional.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
final readonly class ScheduledReportKinds {

	/**
	 * Bundle the optional report kinds.
	 *
	 * @param ?ConnectionHealthReportInterface  $connectionReports Runs the connection-health kind.
	 * @param ?ScheduledTemplateReportInterface $templateReports   Runs the report-template kind.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function __construct(
		public ?ConnectionHealthReportInterface $connectionReports = null,
		public ?ScheduledTemplateReportInterface $templateReports = null,
	) {
	}//end __construct()
}//end class
