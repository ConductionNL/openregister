<?php

/**
 * Replacing the occupant of a slot moves access, so it goes on the trail.
 *
 * A grant to a party role (a slot) is resolved against whoever holds the role
 * at the moment access is evaluated. That is what lets the occupant change
 * with no grant edited, and it is also why the grant itself never records the
 * change: nothing about the grant moved. The record of who gained and who
 * lost the access therefore has to be written where the occupant changes,
 * which is a person's link on the object being added, changed or removed.
 *
 * Only a change that can move access is recorded: a link naming a Nextcloud
 * user (a party without an account and a CardDAV contact cannot sign in, so
 * they never hold a slot's verbs), on an object whose own block names a slot.
 * When the object cannot be read, the change is recorded anyway against the
 * link's object: a missing entry is the failure an access reviewer cannot
 * recover from, and a superfluous one costs a row.
 *
 * The entry is an ordinary object event on the existing hash-chained trail
 * (`AuditTrailMapper::recordObjectEvent`); the trail's structure is untouched.
 * A failure to record is logged and never undoes the link change, which has
 * already been committed by the time the event is dispatched.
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

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\AbstractPersonLinkEvent;
use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes one audit entry when the occupant of a slot on an object changes.
 *
 * @template-implements IEventListener<AbstractPersonLinkEvent>
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
 */
class SlotOccupantAuditListener implements IEventListener {

	/**
	 * The audit action written when the occupant of a slot changes.
	 *
	 * @var string
	 */
	public const ACTION = 'party.slot-occupant-changed';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object layer, to read the object's own block.
	 * @param AuditTrailMapperInterface $audit   The hash-chained audit trail.
	 * @param LoggerInterface           $logger  Says why an entry could not be written.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly AuditTrailMapperInterface $audit,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a change to a user's role on an object when it can move slot access.
	 *
	 * @param Event $event A person-link event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof AbstractPersonLinkEvent) === false) {
			return;
		}

		$link = self::storedUserLink(event: $event);
		if ($link === null) {
			return;
		}

		$this->recordSafely(event: $event, link: $link);
	}//end handle()

	/**
	 * The event's link, when it is a stored row that names a Nextcloud user on an object; else null.
	 *
	 * The event carries the Kernel interface; only a stored link row carries the columns read here.
	 *
	 * @param AbstractPersonLinkEvent $event The link event.
	 *
	 * @return (ContactLinkInterface&Entity)|null
	 */
	private static function storedUserLink(AbstractPersonLinkEvent $event): (ContactLinkInterface&Entity)|null {
		$link = $event->getLink();
		if ($link instanceof Entity === false || self::isUserLink(link: $link) === false) {
			return null;
		}

		if ((string)($link->getObjectUuid() ?? '') === '') {
			return null;
		}

		return $link;
	}//end storedUserLink()

	/**
	 * Record the change, logging a failure instead of letting it break the link's save.
	 *
	 * @param AbstractPersonLinkEvent     $event The link event.
	 * @param ContactLinkInterface&Entity $link  The link as stored (or as it was, on removal).
	 *
	 * @return void
	 */
	private function recordSafely(AbstractPersonLinkEvent $event, ContactLinkInterface&Entity $link): void {
		$objectUuid = (string)$link->getObjectUuid();
		try {
			$this->record(event: $event, link: $link, objectUuid: $objectUuid);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[SlotOccupantAuditListener] Could not record a slot occupant change',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $objectUuid, 'error' => $e->getMessage()]
			);
		}
	}//end recordSafely()

	/**
	 * Whether a link names a Nextcloud user rather than a vCard or a party.
	 *
	 * @param ContactLinkInterface $link The link.
	 *
	 * @return bool
	 */
	private static function isUserLink(ContactLinkInterface $link): bool {
		$userId = $link->getUserId();

		return $userId !== null && $userId !== '';
	}//end isUserLink()

	/**
	 * Write the entry, unless the object is readable and names no slot.
	 *
	 * @param AbstractPersonLinkEvent $event      The link event.
	 * @param ContactLinkInterface&Entity $link     The link as stored (or as it was, on removal).
	 * @param string                  $objectUuid The object the link is on.
	 *
	 * @return void
	 */
	private function record(AbstractPersonLinkEvent $event, ContactLinkInterface&Entity $link, string $objectUuid): void {
		$change = new SlotOccupantChange(event: $event, link: $link);
		$object = $this->readObject(objectUuid: $objectUuid);
		$slots  = self::slotsOf(change: $change, object: $object);
		if ($slots === null) {
			return;
		}

		$this->audit->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: ($object ?? $change->standIn(objectUuid: $objectUuid)),
				action: self::ACTION,
				context: $change->context(slots: $slots, objectRead: ($object !== null))
			)
		);
	}//end record()

	/**
	 * The slots the link's role fills on the object, or null when the change moved no access.
	 *
	 * An object that could not be read has no known slots: the entry is still written, with none.
	 *
	 * @param SlotOccupantChange $change The occupant change.
	 * @param ObjectEntity|null  $object The object, null when it could not be read.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private static function slotsOf(SlotOccupantChange $change, ?ObjectEntity $object): ?array {
		if ($object === null) {
			return [];
		}

		$slots = $change->slotsOn(object: $object);
		if ($slots === []) {
			// No slot on this object: the role grants nobody anything, so
			// changing its occupant moved no access.
			return null;
		}

		return $slots;
	}//end slotsOf()

	/**
	 * The object with its own block, read without RBAC and without a read audit, or null.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private function readObject(string $objectUuid): ?ObjectEntity {
		try {
			return $this->objects->findSilent($objectUuid, null, false, false);
		} catch (Throwable $e) {
			return null;
		}
	}//end readObject()
}//end class
