<?php

/**
 * NcWebPushQueue: where the web-push ride-along of an in-app notice is queued, and who may get it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCP\BackgroundJob\IJobList;
use OCP\IUserManager;

/**
 * The two optional collaborators {@see NcNotificationSender} uses for the web-push ride-along:
 * the job list a push job is queued on, and the user manager that checks a recipient is a
 * real user. Without the job list no push is queued; without the user manager every
 * recipient is taken as checked by the caller.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NcWebPushQueue {
	/**
	 * Constructor.
	 *
	 * @param IUserManager|null $userManager Checks that a recipient is a real user.
	 * @param IJobList|null     $jobList     Queues one web-push dispatch job per recipient.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly ?IUserManager $userManager=null,
		public readonly ?IJobList $jobList=null,
	) {
	}//end __construct()
}//end class
