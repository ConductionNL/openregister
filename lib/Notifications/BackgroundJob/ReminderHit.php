<?php

/**
 * One object a reminder rule's sweep matched.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The sweep's fire and one object it matched, as the reminder step handles them together.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ReminderHit {

	/**
	 * Constructor.
	 *
	 * @param ScheduledFire $fire   The fire.
	 * @param ObjectEntity  $object The object.
	 */
	public function __construct(
		public ScheduledFire $fire,
		public ObjectEntity $object,
	) {
	}//end __construct()
}//end class
