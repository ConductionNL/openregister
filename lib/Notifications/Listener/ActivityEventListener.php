<?php

/**
 * OpenRegister ActivityEventListener.
 *
 * Listens to OpenRegister entity events and publishes corresponding activity events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Event\SoftDeleteAnnouncements;
use OCA\OpenRegister\Notifications\Service\ActivityService;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Event listener that bridges OpenRegister entity events to Nextcloud Activity.
 *
 * @implements IEventListener<Event>
 */
class ActivityEventListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param ActivityService $activityService The activity publishing service.
	 */
	public function __construct(
		private ActivityService $activityService,
	) {
	}//end __construct()

	/**
	 * The single-entity events, in the order they are checked, each with the
	 * getter for its entity and the ActivityService method that publishes it.
	 *
	 * @var array<class-string<Event>, array{0: string, 1: string}>
	 */
	private const PUBLISHERS = [
		ObjectCreatedEvent::class => ['getObject', 'publishObjectCreated'],
		ObjectDeletedEvent::class => ['getObject', 'publishObjectDeleted'],
		RegisterCreatedEvent::class => ['getRegister', 'publishRegisterCreated'],
		RegisterUpdatedEvent::class => ['getNewRegister', 'publishRegisterUpdated'],
		RegisterDeletedEvent::class => ['getRegister', 'publishRegisterDeleted'],
		SchemaCreatedEvent::class => ['getSchema', 'publishSchemaCreated'],
		SchemaUpdatedEvent::class => ['getNewSchema', 'publishSchemaUpdated'],
		SchemaDeletedEvent::class => ['getSchema', 'publishSchemaDeleted'],
	];

	/**
	 * Handle an incoming event and delegate to the appropriate ActivityService method.
	 *
	 * An object update is the one event that publishes two entities, the new
	 * and the old object; every other event publishes the one entity it carries.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 */
	#[\Override]
	public function handle(Event $event): void {
		// A quiet write puts nothing on anyone's activity stream.
		if ((new QuietWrites())->silences(event: $event) === true) {
			return;
		}

		if ($this->publishedSoftDelete(event: $event) === true) {
			return;
		}

		if ($this->publishedUpdate(event: $event) === true) {
			return;
		}

		$this->publishCarriedEntity(event: $event);
	}//end handle()

	/**
	 * Publish an object update, the one event that carries both the new and the old object.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool Whether the event was an object update and was published.
	 */
	private function publishedUpdate(Event $event): bool {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return false;
		}

		$this->activityService->publishObjectUpdated(
			$event->getNewObject(),
			$event->getOldObject()
		);
		return true;
	}//end publishedUpdate()

	/**
	 * Publish a soft delete the event announces, once per object.
	 *
	 * One soft delete is one "deleted" entry, whether it arrives as the update
	 * that stamps it, the soft delete event, or both.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool Whether the event announces a soft delete, published or already published.
	 */
	private function publishedSoftDelete(Event $event): bool {
		$announcements = new SoftDeleteAnnouncements(consumer: 'activity');
		$softDeleted   = $announcements->deletedObject(event: $event);
		if ($softDeleted === null) {
			return false;
		}

		if ($announcements->isFirst(object: $softDeleted) === true) {
			$this->activityService->publishObjectDeleted($softDeleted);
		}

		return true;
	}//end publishedSoftDelete()

	/**
	 * Publish the one entity a single-entity event carries, if the event is one of them.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 */
	private function publishCarriedEntity(Event $event): void {
		foreach (self::PUBLISHERS as $eventClass => [$getter, $publish]) {
			if ($event instanceof $eventClass) {
				$this->activityService->{$publish}($event->{$getter}());
				return;
			}
		}
	}//end publishCarriedEntity()
}//end class
