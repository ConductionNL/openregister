<?php

/**
 * Tests for the geo-fence enter and exit listener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Search\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectEnteredGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectExitedGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Search\Listener\GeoFenceMoveListener;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceLocator;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-entering-a-geo-fence
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-leaving-a-geo-fence
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-moving-inside-a-geo-fence-fires-nothing
 */
class GeoFenceMoveListenerTest extends TestCase {
	/** @var list<object> */
	private array $dispatched = [];

	/**
	 * A listener over a schema with the given configuration.
	 *
	 * @param array<string,mixed>|null $configuration The schema's configuration.
	 *
	 * @return GeoFenceMoveListener
	 */
	private function listener(?array $configuration): GeoFenceMoveListener {
		$schema = $this->createMock(originalClassName: Schema::class);
		$schema->method('getConfiguration')->willReturn($configuration);
		$mapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$mapper->method('find')->with('vehicles')->willReturn($schema);

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});

		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new GeoFenceMoveListener(dispatcher: $dispatcher, locator: new GeoFenceLocator(schemaMapper: $mapper, logger: $logger));
	}

	/**
	 * A geo-fence entry over a lon/lat box.
	 *
	 * @param string       $name   Its name.
	 * @param list<string> $events The event types it fires.
	 *
	 * @return array<string,mixed>
	 */
	private function zone(string $name, array $events): array {
		return [
			'name' => $name,
			'property' => 'location',
			'boundaryId' => $name . '-boundary',
			'polygon' => [
				'type' => 'Polygon',
				'coordinates' => [[[4.88, 52.38], [4.92, 52.38], [4.92, 52.40], [4.88, 52.40], [4.88, 52.38]]],
			],
			'events' => $events,
		];
	}

	/**
	 * A vehicle at a position.
	 *
	 * @param float $lon Longitude.
	 * @param float $lat Latitude.
	 *
	 * @return ObjectEntity
	 */
	private function vehicle(float $lon, float $lat): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('vehicles');
		$object->setUuid('vehicle-1');
		$object->setObject(['location' => ['type' => 'Point', 'coordinates' => [$lon, $lat]]]);
		return $object;
	}

	/**
	 * A vehicle moving from outside into the zone fires one enter event with the object, the geo-fence and the time.
	 *
	 * @return void
	 */
	public function testAVehicleMovingIntoTheZoneFiresOneEnterEvent(): void {
		$listener = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'low-emission-zone-centre', events: ['enter', 'exit'])]]);
		$moved = $this->vehicle(lon: 4.90, lat: 52.39);

		$listener->handle(new ObjectUpdatedEvent(newObject: $moved, oldObject: $this->vehicle(lon: 4.90, lat: 52.30)));

		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(expected: ObjectEnteredGeoFenceEvent::class, actual: $event);
		$this->assertSame(expected: $moved, actual: $event->getObject());
		$this->assertSame(expected: 'low-emission-zone-centre', actual: $event->getGeoFenceName());
		$this->assertSame(expected: 'low-emission-zone-centre-boundary', actual: $event->getBoundaryId());
		$this->assertInstanceOf(expected: DateTimeImmutable::class, actual: $event->getOccurredAt());
	}

	/**
	 * A vehicle moving out of the zone fires one exit event and no enter event.
	 *
	 * @return void
	 */
	public function testAVehicleMovingOutOfTheZoneFiresOneExitEvent(): void {
		$listener = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'low-emission-zone-centre', events: ['enter', 'exit'])]]);

		$listener->handle(new ObjectUpdatedEvent(newObject: $this->vehicle(lon: 4.90, lat: 52.30), oldObject: $this->vehicle(lon: 4.90, lat: 52.39)));

		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
		$this->assertInstanceOf(expected: ObjectExitedGeoFenceEvent::class, actual: $this->dispatched[0]);
		$this->assertSame(expected: 'low-emission-zone-centre', actual: $this->dispatched[0]->getGeoFenceName());
	}

	/**
	 * A vehicle moving to another place inside the zone fires nothing.
	 *
	 * @return void
	 */
	public function testMovingInsideTheZoneFiresNothing(): void {
		$listener = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'low-emission-zone-centre', events: ['enter', 'exit'])]]);

		$listener->handle(new ObjectUpdatedEvent(newObject: $this->vehicle(lon: 4.91, lat: 52.39), oldObject: $this->vehicle(lon: 4.90, lat: 52.39)));

		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * A vehicle that stays outside the zone fires nothing.
	 *
	 * @return void
	 */
	public function testMovingOutsideTheZoneFiresNothing(): void {
		$listener = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'low-emission-zone-centre', events: ['enter', 'exit'])]]);

		$listener->handle(new ObjectUpdatedEvent(newObject: $this->vehicle(lon: 4.90, lat: 52.31), oldObject: $this->vehicle(lon: 4.90, lat: 52.30)));

		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * A geo-fence that lists only exit does not fire on entering, and one that lists only enter does not fire on leaving.
	 *
	 * @return void
	 */
	public function testAGeoFenceFiresOnlyTheEventTypesItLists(): void {
		$exitOnly = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'a', events: ['exit'])]]);
		$exitOnly->handle(new ObjectUpdatedEvent(newObject: $this->vehicle(lon: 4.90, lat: 52.39), oldObject: $this->vehicle(lon: 4.90, lat: 52.30)));
		$this->assertSame(expected: [], actual: $this->dispatched);

		$enterOnly = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'a', events: ['enter'])]]);
		$enterOnly->handle(new ObjectUpdatedEvent(newObject: $this->vehicle(lon: 4.90, lat: 52.30), oldObject: $this->vehicle(lon: 4.90, lat: 52.39)));
		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * An update without an old object, a create event and a schema without geo-fences fire nothing.
	 *
	 * @return void
	 */
	public function testEventsThatAreNotAMoveFireNothing(): void {
		$listener = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'a', events: ['enter', 'exit'])]]);
		$inside = $this->vehicle(lon: 4.90, lat: 52.39);

		$listener->handle(new ObjectUpdatedEvent(newObject: $inside, oldObject: null));
		$listener->handle(new ObjectCreatedEvent(object: $inside));
		$this->listener(configuration: ['other' => true])->handle(
			new ObjectUpdatedEvent(newObject: $inside, oldObject: $this->vehicle(lon: 4.90, lat: 52.30))
		);

		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * A quiet write fires no geo-fence event.
	 *
	 * @return void
	 */
	public function testAQuietWriteFiresNothing(): void {
		$listener = $this->listener(configuration: ['geoFences' => [$this->zone(name: 'a', events: ['enter'])]]);
		$event = new ObjectUpdatedEvent(newObject: $this->vehicle(lon: 4.90, lat: 52.39), oldObject: $this->vehicle(lon: 4.90, lat: 52.30));

		(new QuietWrites())->during(static function () use ($listener, $event): void {
			$listener->handle($event);
		});

		$this->assertSame(expected: [], actual: $this->dispatched);
	}
}//end class
