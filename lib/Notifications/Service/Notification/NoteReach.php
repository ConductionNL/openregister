<?php

/**
 * NoteReach: whom a noteAdded firing reaches.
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

/**
 * The note's author and excerpt, and the read check its recipients pass.
 *
 * Both are only read for a `noteAdded` firing; any other trigger leaves them unset.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class NoteReach {
	/**
	 * Constructor.
	 *
	 * @param ?NoteTriggerContext $notes    The note's author and excerpt, and the author exclusion, of a `noteAdded` firing.
	 * @param ?ReadableRecipients $readable The read check a `noteAdded` firing's recipients pass.
	 */
	public function __construct(
		public NoteTriggerContext|null $notes=null,
		public ReadableRecipients|null $readable=null,
	) {
	}//end __construct()
}//end class
