<?php

/**
 * The sweep's moment and the calendar its business units are counted on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\BusinessCalendarInterface;

/**
 * The sweep's moment and the calendar its business units are counted on.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ReminderClock {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable              $now      The sweep's moment.
	 * @param BusinessCalendarInterface|null $calendar The calendar business units are counted on.
	 */
	public function __construct(
		public readonly DateTimeImmutable $now,
		public readonly ?BusinessCalendarInterface $calendar = null,
	) {
	}//end __construct()
}//end class
