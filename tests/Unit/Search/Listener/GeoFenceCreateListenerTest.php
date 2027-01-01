<?php

/**
 * Tests for the geo-fence create listener.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCA\OpenRegister\Search\Listener\GeoFenceCreateListener;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceLocator;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
 */
class GeoFenceCreateListenerTest extends TestCase {
	/** @var list<object> */
	private array $dispatched = [];

	/** @var list<string> */
	private array $warnings = [];

	/**
	 * A listener over a schema with the given configuration.
	 *
	 * @param array<string,mixed>|null $configuration The schema's configuration.
	 *
	 * @return GeoFenceCreateListener
	 */
	private function listener(?array $configuration): GeoFenceCreateListener {
		$schema = $this->createMock(originalClassName: Schema::class);
		$schema->method('getConfiguration')->willReturn($configuration);
		$mapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$mapper->method('find')->with('reports')->willReturn($schema);

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message, array $context): void {
			$this->warnings[] = $context['message'];
		});

		return new GeoFenceCreateListener(locator: new GeoFenceLocator(schemaMapper: $mapper, logger: $logger), dispatcher: $dispatcher);
	}

	/**
	 * A geo-fence entry over a lon/lat box.
	 *
	 * @param string $name  Its name.
	 * @param float  $west  West edge.
	 * @param float  $south South edge.
	 * @param float  $east  East edge.
	 * @param float  $north North edge.
	 *
	 * @return array<string,mixed>
	 */
	private function entry(string $name, float $west, float $south, float $east, float $north): array {
		return [
			'name' => $name,
			'property' => 'location',
			'boundaryId' => $name . '-boundary',
			'polygon' => [
				'type' => 'Polygon',
				'coordinates' => [[[$west, $south], [$east, $south], [$east, $north], [$west, $north], [$west, $south]]],
			],
			'events' => ['create'],
		];
	}

	/**
	 * A report at a position.
	 *
	 * @param float $lon Longitude.
	 * @param float $lat Latitude.
	 *
	 * @return ObjectEntity
	 */
	private function report(float $lon, float $lat): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('reports');
		$object->setObject(['title' => 'Broken streetlight', 'location' => ['type' => 'Point', 'coordinates' => [$lon, $lat]]]);
		return $object;
	}

	/**
	 * A report created inside district north fires one event with its data name and boundary.
	 *
	 * @return void
	 */
	public function testAReportCreatedInsideDistrictNorthFiresOneEventWithItsDataNameAndBoundary(): void {
		$report = $this->report(lon: 4.90, lat: 52.39);
		$north = $this->entry(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);
		$listener = $this->listener(configuration: ['geoFences' => [$north]]);

		$listener->handle(new ObjectCreatedEvent(object: $report));

		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(expected: ObjectCreatedInGeoFenceEvent::class, actual: $event);
		$this->assertSame(expected: $report, actual: $event->getObject());
		$this->assertSame(expected: 'Broken streetlight', actual: $event->getObject()->getObject()['title']);
		$this->assertSame(expected: 'district-north', actual: $event->getGeoFenceName());
		$this->assertSame(expected: 'district-north-boundary', actual: $event->getBoundaryId());
	}

	/**
	 * An object in the overlap fires one event per geo-fence.
	 *
	 * @return void
	 */
	public function testAnObjectInTheOverlapFiresOneEventPerGeoFence(): void {
		$listener = $this->listener(configuration: ['geoFences' => [
			$this->entry(name: 'district-centre', west: 4.87, south: 52.36, east: 4.91, north: 52.38),
			$this->entry(name: 'low-emission-zone', west: 4.89, south: 52.37, east: 4.93, north: 52.39),
		]]);

		$listener->handle(new ObjectCreatedEvent(object: $this->report(lon: 4.90, lat: 52.375)));

		$names = array_map(static fn (ObjectCreatedInGeoFenceEvent $e): string => $e->getGeoFenceName(), $this->dispatched);
		$this->assertSame(expected: ['district-centre', 'low-emission-zone'], actual: $names);
	}

	/**
	 * An object outside every geo-fence fires nothing.
	 *
	 * @return void
	 */
	public function testAnObjectOutsideEveryGeoFenceFiresNothing(): void {
		$north = $this->entry(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);
		$listener = $this->listener(configuration: ['geoFences' => [$north]]);

		$listener->handle(new ObjectCreatedEvent(object: $this->report(lon: 4.90, lat: 52.30)));

		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * An update fires nothing in this change.
	 *
	 * @return void
	 */
	public function testAnUpdateFiresNothingInThisChange(): void {
		$north = $this->entry(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);
		$listener = $this->listener(configuration: ['geoFences' => [$north]]);
		$report = $this->report(lon: 4.90, lat: 52.39);

		$listener->handle(new ObjectUpdatedEvent(newObject: $report, oldObject: $report));

		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * A schema without geo-fences fires nothing.
	 *
	 * @return void
	 */
	public function testASchemaWithoutGeoFencesFiresNothing(): void {
		$this->listener(configuration: ['other' => true])->handle(new ObjectCreatedEvent(object: $this->report(lon: 4.90, lat: 52.39)));

		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * An invalid declaration is logged and fires nothing.
	 *
	 * @return void
	 */
	public function testAnInvalidDeclarationIsLoggedAndFiresNothing(): void {
		$tiny = $this->entry(name: 'kiosk', west: 4.89, south: 52.37, east: 4.89005, north: 52.37005);
		$listener = $this->listener(configuration: ['geoFences' => [$tiny]]);

		$listener->handle(new ObjectCreatedEvent(object: $this->report(lon: 4.89002, lat: 52.37002)));

		$this->assertSame(expected: [], actual: $this->dispatched);
		$this->assertCount(expectedCount: 1, haystack: $this->warnings);
		$this->assertStringContainsString(needle: 'Geo-fence "kiosk"', haystack: $this->warnings[0]);
	}

	/**
	 * A quiet create fires nothing also when dispatched after the scope.
	 *
	 * @return void
	 */
	public function testAQuietCreateFiresNothingAlsoWhenDispatchedAfterTheScope(): void {
		$north = $this->entry(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);
		$listener = $this->listener(configuration: ['geoFences' => [$north]]);
		$report = $this->report(lon: 4.90, lat: 52.39);
		$event = (new QuietWrites())->during(static fn (): ObjectCreatedEvent => new ObjectCreatedEvent(object: $report));

		$listener->handle($event);

		$this->assertTrue(condition: $event->isQuiet());
		$this->assertSame(expected: [], actual: $this->dispatched);
	}

	/**
	 * A create inside the quiet scope fires nothing.
	 *
	 * @return void
	 */
	public function testACreateInsideTheQuietScopeFiresNothing(): void {
		$north = $this->entry(name: 'district-north', west: 4.88, south: 52.38, east: 4.92, north: 52.40);
		$listener = $this->listener(configuration: ['geoFences' => [$north]]);
		$report = $this->report(lon: 4.90, lat: 52.39);
		$event = new ObjectCreatedEvent(object: $report);

		(new QuietWrites())->during(static function () use ($listener, $event): void {
			$listener->handle($event);
		});

		$this->assertSame(expected: [], actual: $this->dispatched);
	}
}
