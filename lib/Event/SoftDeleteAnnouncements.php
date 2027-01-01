<?php

/**
 * OpenRegister SoftDeleteAnnouncements
 *
 * Tells a listener that records deletions which object events announce a soft
 * delete, and whether it already recorded that soft delete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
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

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;

/**
 * One soft delete, recorded once.
 *
 * A soft delete reaches listeners as the ObjectUpdatedEvent that stamps
 * `_deleted` on the object. The normal delete (ObjectSoftRemoval) also
 * dispatches a soft ObjectDeletedEvent for the same stamp; erasure,
 * retention, merge, cascade and orphan clean-up only dispatch the update.
 * A listener that records deletions asks deletedObject() for the object an
 * event soft-deletes and isFirst() whether it has recorded that stamp yet,
 * so every path yields one deletion record, whichever event arrives first.
 *
 * The recorded stamps are kept per process and per consumer, so listener
 * instances resolved separately for each event share them.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SoftDeleteAnnouncements {

	/**
	 * The most stamps kept per consumer; the oldest is forgotten first.
	 *
	 * @var integer
	 */
	private const MAX_KEPT = 4096;

	/**
	 * Constructor.
	 *
	 * @param string $consumer The listener that records, e.g. 'activity'.
	 */
	public function __construct(
		private readonly string $consumer,
	) {
	}//end __construct()

	/**
	 * The object an event soft-deletes, or null when it announces no soft delete.
	 *
	 * An update soft-deletes when the stored object carried no deletion stamp
	 * and the written one does; a deleted event when it is marked soft.
	 *
	 * @param Event $event The object event.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function deletedObject(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectDeletedEvent) {
			if ($event->isSoft() === true) {
				return $event->getObject();
			}

			return null;
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return $this->stampedByUpdate(event: $event);
		}

		return null;
	}//end deletedObject()

	/**
	 * The written object when an update stamps a deletion the stored object did not carry.
	 *
	 * @param ObjectUpdatedEvent $event The update event.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function stampedByUpdate(ObjectUpdatedEvent $event): ?ObjectEntity {
		$old = $event->getOldObject();
		$new = $event->getNewObject();
		if ($old !== null && $old->isSoftDeleted() === false && $new->isSoftDeleted() === true) {
			return $new;
		}

		return null;
	}//end stampedByUpdate()

	/**
	 * Whether this consumer records this soft delete for the first time; remembers it.
	 *
	 * @param ObjectEntity $object The soft-deleted object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function isFirst(ObjectEntity $object): bool {
		$key  = $object->getUuid() . '|' . json_encode($object->getDeleted());
		$kept = $this->recorded();
		if (isset($kept[$key]) === true) {
			return false;
		}

		$kept[$key] = true;
		if (count($kept) > self::MAX_KEPT) {
			array_shift($kept);
		}

		$this->recorded(kept: $kept);

		return true;
	}//end isFirst()

	/**
	 * The stamps this consumer recorded in this process; replaced first when given.
	 *
	 * @param array<string, true>|null $kept The stamps to keep, or null to only read them.
	 *
	 * @return array<string, true>
	 */
	private function recorded(?array $kept=null): array {
		// A method's static variable is shared by every instance of this final class.
		static $recorded = [];
		if ($kept !== null) {
			$recorded[$this->consumer] = $kept;
		}

		return ($recorded[$this->consumer] ?? []);
	}//end recorded()
}//end class
