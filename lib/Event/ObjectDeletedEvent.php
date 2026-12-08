<?php

/**
 * OpenRegister ObjectDeletedEvent
 *
 * This file contains the event class dispatched when an object is deleted
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Event;

/**
 * Event dispatched when an object is deleted
 *
 * Fired for a soft delete (the row is marked deleted and can be restored) as
 * well as for a permanent one. A listener that removes what belongs to the
 * object (notes, watchers, read state) asks isSoft() and waits for the
 * permanent delete, so a restored object keeps them.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class ObjectDeletedEvent extends AbstractObjectEntityEvent {
	/**
	 * Whether the object was only marked deleted and can still be restored.
	 *
	 * @var boolean
	 */
	private bool $soft = false;

	/**
	 * The same event for a soft delete: the object was only marked deleted.
	 *
	 * @return static A copy of this event that says it is soft.
	 *
	 * @spec openspec/changes/a-delete-is-announced-and-can-notify/specs/object-events/spec.md
	 */
	public function asSoft(): static {
		$soft       = clone $this;
		$soft->soft = true;

		return $soft;
	}//end asSoft()

	/**
	 * Whether the object was only marked deleted and can still be restored.
	 *
	 * @return bool True for a soft delete, false for a permanent one.
	 *
	 * @spec openspec/changes/a-delete-is-announced-and-can-notify/specs/object-events/spec.md
	 */
	public function isSoft(): bool {
		return $this->soft;
	}//end isSoft()
}//end class
