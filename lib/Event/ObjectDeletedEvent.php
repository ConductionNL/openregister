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

use OCA\OpenRegister\Db\ObjectEntity;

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
	 * Construct the event.
	 *
	 * @param ObjectEntity $object The deleted object, as it was before the delete.
	 * @param bool         $soft   Whether the object was only marked deleted and can be restored.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the event's own readonly field, read by isSoft(); it selects no behaviour here.
	 */
	public function __construct(ObjectEntity $object, private readonly bool $soft=false) {
		parent::__construct(object: $object);
	}//end __construct()

	/**
	 * Whether the object was only marked deleted and can still be restored.
	 *
	 * @return bool True for a soft delete, false for a permanent one.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function isSoft(): bool {
		return $this->soft;
	}//end isSoft()
}//end class
