<?php

/**
 * One change to the occupant of a slot, as the audit entry describes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\AbstractPersonLinkEvent;
use OCA\OpenRegister\Event\PersonLinkedEvent;
use OCA\OpenRegister\Event\PersonUnlinkedEvent;
use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlots;
use OCP\AppFramework\Db\Entity;

/**
 * The link event and the stored link {@see SlotOccupantAuditListener} records: what happened,
 * to which role and user, and the object the entry is written against.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */
final class SlotOccupantChange {

	/**
	 * Constructor.
	 *
	 * @param AbstractPersonLinkEvent     $event The link event.
	 * @param ContactLinkInterface&Entity $link  The link as stored (or as it was, on removal).
	 */
	public function __construct(
		private readonly AbstractPersonLinkEvent $event,
		private readonly ContactLinkInterface&Entity $link,
	) {
	}//end __construct()

	/**
	 * The slots the object's own block names; none means the change moved no access.
	 *
	 * @param ObjectEntity $object The object the link is on.
	 *
	 * @return array<int|string, mixed> The slots.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function slotsOn(ObjectEntity $object): array {
		return PartyRoleSlots::slotsNamedIn(block: $object->getAuthorization());
	}//end slotsOn()

	/**
	 * An entity naming the link's object, for an entry when the object could not be read.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return ObjectEntity The stand-in.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function standIn(string $objectUuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($objectUuid);
		$object->setRegister(self::idOrNull(id: $this->link->getRegisterId()));
		$object->setSchema(self::idOrNull(id: $this->link->getSchemaId()));

		return $object;
	}//end standIn()

	/**
	 * The context of the audit entry.
	 *
	 * @param array<int|string, mixed> $slots      The slots the object names (empty when it was not read).
	 * @param bool                     $objectRead Whether the object itself could be read.
	 *
	 * @return array<string, mixed> The context.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
	 */
	public function context(array $slots, bool $objectRead): array {
		return [
			'change' => self::changeOf(event: $this->event),
			'role' => $this->link->getRole(),
			'user' => $this->link->getUserId(),
			'validFrom' => $this->link->getValidFrom()?->format('Y-m-d'),
			'validUntil' => $this->link->getValidUntil()?->format('Y-m-d'),
			'slots' => $slots,
			'objectRead' => $objectRead,
		];
	}//end context()

	/**
	 * A stored id as the entity's string form, or null when there is none.
	 *
	 * @param mixed $id The id.
	 *
	 * @return string|null The id.
	 */
	private static function idOrNull(mixed $id): ?string {
		if (is_int($id) === false && is_string($id) === false) {
			return null;
		}

		return (string)$id;
	}//end idOrNull()

	/**
	 * What happened to the link.
	 *
	 * @param AbstractPersonLinkEvent $event The event.
	 *
	 * @return string `linked`, `unlinked` or `updated`.
	 */
	private static function changeOf(AbstractPersonLinkEvent $event): string {
		if ($event instanceof PersonLinkedEvent) {
			return 'linked';
		}

		if ($event instanceof PersonUnlinkedEvent) {
			return 'unlinked';
		}

		return 'updated';
	}//end changeOf()
}//end class
