<?php

/**
 * A reminder that is due, with the plan it is due under.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\Notifications\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCA\OpenRegister\Notifications\Service\Notification\ReminderDecision;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;

/**
 * The rule's reminder plan and the decision that a reminder is due.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ReminderDue {

	/**
	 * Constructor.
	 *
	 * @param ReminderPlan     $plan     The plan.
	 * @param ReminderDecision $decision The due decision, carrying its progress.
	 */
	public function __construct(
		public ReminderPlan $plan,
		public ReminderDecision $decision,
	) {
	}//end __construct()
}//end class
