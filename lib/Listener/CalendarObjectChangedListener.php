<?php

/**
 * Inbound half of the calendar leaf: a created, updated, moved or restored
 * calendar object refreshes the link rows that point at it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-calendar/spec.md#requirement-inbound-calendar-changes-refresh-the-link-table-req-cal-inb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\CalendarEvent\CalendarLinkInboundSync;
use OCA\OpenRegister\Service\CalendarEvent\InboundCalendarObject;
use OCP\Calendar\Events\AbstractCalendarObjectEvent;
use OCP\Calendar\Events\CalendarObjectCreatedEvent;
use OCP\Calendar\Events\CalendarObjectMovedEvent;
use OCP\Calendar\Events\CalendarObjectRestoredEvent;
use OCP\Calendar\Events\CalendarObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Created and restored objects gain their link row when tagged; every change
 * refreshes the cached fields of the rows that already exist. A failure here is
 * logged and never reaches the calendar write that fired the event.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/integration-calendar/spec.md#requirement-inbound-calendar-changes-refresh-the-link-table-req-cal-inb-001
 */
class CalendarObjectChangedListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param CalendarLinkInboundSync $sync   The link-row sync.
	 * @param LoggerInterface         $logger Failure reporting.
	 */
	public function __construct(
		private readonly CalendarLinkInboundSync $sync,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a calendar-object event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-calendar/spec.md#requirement-inbound-calendar-changes-refresh-the-link-table-req-cal-inb-001
	 */
	#[\Override]
	public function handle(Event $event): void {
		try {
			$this->dispatch(event: $event);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[CalendarObjectChangedListener] Calendar link refresh failed: ' . $e->getMessage(),
				['exception' => $e]
			);
		}
	}//end handle()

	/**
	 * Route the event to the sync.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	private function dispatch(Event $event): void {
		if ($event instanceof CalendarObjectMovedEvent) {
			$this->dispatchMoved(event: $event);
			return;
		}

		if ($event instanceof AbstractCalendarObjectEvent) {
			$this->dispatchInPlace(event: $event);
		}
	}//end dispatch()

	/**
	 * A moved object refreshes its link rows from the source to the target calendar.
	 *
	 * @param CalendarObjectMovedEvent $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `InboundCalendarObject` is built through its named constructors.
	 */
	private function dispatchMoved(CalendarObjectMovedEvent $event): void {
		$target = InboundCalendarObject::fromEventPayload(
			calendarId: $event->getTargetCalendarId(),
			calendarData: $event->getTargetCalendarData(),
			objectData: $event->getObjectData()
		);
		$source = InboundCalendarObject::fromEventPayload(
			calendarId: $event->getSourceCalendarId(),
			calendarData: $event->getSourceCalendarData(),
			objectData: $event->getObjectData()
		);
		$this->sync->refresh(object: $target, source: $source);
	}//end dispatchMoved()

	/**
	 * A created or restored object gains its link row; it and an updated object refresh in place.
	 *
	 * @param AbstractCalendarObjectEvent $event The event.
	 *
	 * @return void
	 */
	private function dispatchInPlace(AbstractCalendarObjectEvent $event): void {
		$linking   = ($event instanceof CalendarObjectCreatedEvent || $event instanceof CalendarObjectRestoredEvent);
		$refreshes = ($linking === true || $event instanceof CalendarObjectUpdatedEvent);
		if ($refreshes === false) {
			return;
		}

		$object = self::objectOf(event: $event);
		if ($linking === true) {
			$this->sync->ensureLinked(object: $object);
		}

		$this->sync->refresh(object: $object, source: $object);
	}//end dispatchInPlace()

	/**
	 * The calendar object an in-place event is about.
	 *
	 * @param AbstractCalendarObjectEvent $event The event.
	 *
	 * @return InboundCalendarObject The object.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `InboundCalendarObject` is built through its named constructors.
	 */
	private static function objectOf(AbstractCalendarObjectEvent $event): InboundCalendarObject {
		return InboundCalendarObject::fromEventPayload(
			calendarId: $event->getCalendarId(),
			calendarData: $event->getCalendarData(),
			objectData: $event->getObjectData()
		);
	}//end objectOf()
}//end class
