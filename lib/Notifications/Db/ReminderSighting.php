<?php

/**
 * What one reminder sweep stores for an object: its progress and the sighting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Notifications\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Db;

/**
 * A reminder's progress and the sighting that carries it: the fingerprint
 * (the progress's anchor value), the evaluation moment and whether it sent.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ReminderSighting {
	/**
	 * Constructor.
	 *
	 * @param ReminderProgress $progress The sent count and the stop reason to store.
	 * @param DedupeSighting   $seen     The fingerprint, the evaluation moment (UTC) and whether this evaluation sent a reminder.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		public ReminderProgress $progress,
		public DedupeSighting $seen,
	) {
	}//end __construct()
}//end class
