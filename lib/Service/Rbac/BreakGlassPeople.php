<?php

/**
 * OpenRegister BreakGlassPeople
 *
 * Who takes a break-glass grant, their groups, and how the declared recipients are told
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;

/**
 * Who takes a break-glass grant, their groups, and how the declared recipients are told ({@see BreakGlassService}).
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
final class BreakGlassPeople {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession         $userSession   Who is asking.
	 * @param IGroupManager        $groupManager  The caller's groups, and the recipients' members.
	 * @param INotificationManager $notifications Tells the declared recipients.
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groupManager,
		public readonly INotificationManager $notifications,
	) {
	}//end __construct()
}//end class
