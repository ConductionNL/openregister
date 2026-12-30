<?php

/**
 * OpenRegister listener: fire an event per geo-fence an object enters or leaves
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Search\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectEnteredGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectExitedGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Search\Service\Geo\GeoFence;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceLocator;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;

/**
 * On an object update, fires ObjectEnteredGeoFenceEvent for every geo-fence that lists `enter`
 * and holds the new location but not the old one, and ObjectExitedGeoFenceEvent for every
 * geo-fence that lists `exit` and held the old location but not the new one.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-entering-a-geo-fence
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-leaving-a-geo-fence
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-moving-inside-a-geo-fence-fires-nothing
 */
class GeoFenceMoveListener implements IEventListener {
	/**
	 * Build the listener.
	 *
	 * @param GeoFenceLocator $locator Finds the geo-fences of the object's schema that contain a location.
	 * @param IEventDispatcher $dispatcher Dispatches the geo-fence events.
	 */
	public function __construct(
		private readonly GeoFenceLocator $locator,
		private readonly IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * Handle an object-updated event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @listener-placement inline cheap-bounded — one schema lookup and an in-memory
	 * point-in-polygon test per geo-fence, for the old and the new location; it only
	 * dispatches events, and the webhook subscribers defer their own delivery.
	 *
	 * A quiet write fires no geo-fence event, for the same reason it fires no webhook.
	 *
	 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-entering-a-geo-fence
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false || (new QuietWrites())->silences(event: $event) === true) {
			return;
		}

		$old = $event->getOldObject();
		if ($old === null) {
			return;
		}

		$new = $event->getNewObject();
		foreach ($this->crossed(from: $new, to: $old, eventType: 'enter') as $fence) {
			$this->dispatcher->dispatchTyped(
				new ObjectEnteredGeoFenceEvent(object: $new, geoFence: ['name' => $fence->name, 'boundaryId' => $fence->boundaryId])
			);
		}

		foreach ($this->crossed(from: $old, to: $new, eventType: 'exit') as $fence) {
			$this->dispatcher->dispatchTyped(
				new ObjectExitedGeoFenceEvent(object: $new, geoFence: ['name' => $fence->name, 'boundaryId' => $fence->boundaryId])
			);
		}
	}//end handle()

	/**
	 * The geo-fences that list the event type and contain one location but not the other.
	 *
	 * @param ObjectEntity $from The object whose location must be inside.
	 * @param ObjectEntity $to The object whose location must be outside.
	 * @param string $eventType The event type, enter or exit.
	 *
	 * @return list<GeoFence> In declaration order.
	 */
	private function crossed(ObjectEntity $from, ObjectEntity $to, string $eventType): array {
		$inside = $this->locator->fencesContaining(object: $from, eventType: $eventType);
		if ($inside === []) {
			return [];
		}

		$already = array_map(
			static fn (GeoFence $fence): string => $fence->name,
			$this->locator->fencesContaining(object: $to, eventType: $eventType)
		);

		return array_values(array_filter($inside, static fn (GeoFence $fence): bool => in_array($fence->name, $already, true) === false));
	}//end crossed()
}//end class
