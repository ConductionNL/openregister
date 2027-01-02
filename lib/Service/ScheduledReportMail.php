<?php

/**
 * OpenRegister Scheduled report mail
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

use OCP\IConfig;
use OCP\Mail\IMailer;

/**
 * The email leg of a report delivery: the mailer and the configuration that names the sender.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
final readonly class ScheduledReportMail {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IMailer $mailer Sends the email-delivery leg (deliveryMode email|both).
	 * @param IConfig $config Resolves the instance's default mail sender.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function __construct(
		public IMailer $mailer,
		public IConfig $config,
	) {
	}//end __construct()
}//end class
