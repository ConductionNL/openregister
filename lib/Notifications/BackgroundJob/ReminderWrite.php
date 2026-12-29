<?php

/**
 * The reminder progress one sweep stores.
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

use OCA\OpenRegister\Notifications\Db\ReminderProgress;

/**
 * The progress a sweep stores for one reminder, and whether it sent one.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ReminderWrite {

	/**
	 * Constructor.
	 *
	 * @param ReminderProgress $progress   The progress.
	 * @param bool             $dispatched Whether this sweep sent a reminder.
	 */
	public function __construct(
		public ReminderProgress $progress,
		public bool $dispatched,
	) {
	}//end __construct()
}//end class
