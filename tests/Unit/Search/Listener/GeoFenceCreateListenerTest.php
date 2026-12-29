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
use OCA\OpenRegister\Search\Service\Geo\GeoFenceDeclaration;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceMatcher;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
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
		$schema = $this->createMock(Schema::class);
		$schema->method('getConfiguration')->willReturn($configuration);
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->with('reports')->willReturn($schema);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
		});

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message, array $context): void {
			$this->warnings[] = $context['message'];
		});

		$evaluator = new GeoSpatialEvaluator();
		return new GeoFenceCreateListener(
			$mapper,
			new GeoFenceDeclaration(),
			new GeoFenceMatcher($evaluator, new GeoFilterApplier($evaluator)),
			$logger,
			$dispatcher,
		);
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

	public function testAReportCreatedInsideDistrictNorthFiresOneEventWithItsDataNameAndBoundary(): void {
		$report = $this->report(4.90, 52.39);
		$listener = $this->listener(['geoFences' => [$this->entry('district-north', 4.88, 52.38, 4.92, 52.40)]]);

		$listener->handle(new ObjectCreatedEvent($report));

		$this->assertCount(1, $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(ObjectCreatedInGeoFenceEvent::class, $event);
		$this->assertSame($report, $event->getObject());
		$this->assertSame('Broken streetlight', $event->getObject()->getObject()['title']);
		$this->assertSame('district-north', $event->getGeoFenceName());
		$this->assertSame('district-north-boundary', $event->getBoundaryId());
	}

	public function testAnObjectInTheOverlapFiresOneEventPerGeoFence(): void {
		$listener = $this->listener(['geoFences' => [
			$this->entry('district-centre', 4.87, 52.36, 4.91, 52.38),
			$this->entry('low-emission-zone', 4.89, 52.37, 4.93, 52.39),
		]]);

		$listener->handle(new ObjectCreatedEvent($this->report(4.90, 52.375)));

		$names = array_map(static fn (ObjectCreatedInGeoFenceEvent $e): string => $e->getGeoFenceName(), $this->dispatched);
		$this->assertSame(['district-centre', 'low-emission-zone'], $names);
	}

	public function testAnObjectOutsideEveryGeoFenceFiresNothing(): void {
		$listener = $this->listener(['geoFences' => [$this->entry('district-north', 4.88, 52.38, 4.92, 52.40)]]);

		$listener->handle(new ObjectCreatedEvent($this->report(4.90, 52.30)));

		$this->assertSame([], $this->dispatched);
	}

	public function testAnUpdateFiresNothingInThisChange(): void {
		$listener = $this->listener(['geoFences' => [$this->entry('district-north', 4.88, 52.38, 4.92, 52.40)]]);
		$report = $this->report(4.90, 52.39);

		$listener->handle(new ObjectUpdatedEvent($report, $report));

		$this->assertSame([], $this->dispatched);
	}

	public function testASchemaWithoutGeoFencesFiresNothing(): void {
		$this->listener(['other' => true])->handle(new ObjectCreatedEvent($this->report(4.90, 52.39)));

		$this->assertSame([], $this->dispatched);
	}

	public function testAnInvalidDeclarationIsLoggedAndFiresNothing(): void {
		$tiny = $this->entry('kiosk', 4.89, 52.37, 4.89005, 52.37005);
		$listener = $this->listener(['geoFences' => [$tiny]]);

		$listener->handle(new ObjectCreatedEvent($this->report(4.89002, 52.37002)));

		$this->assertSame([], $this->dispatched);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('Geo-fence "kiosk"', $this->warnings[0]);
	}

	public function testAQuietCreateFiresNothingAlsoWhenDispatchedAfterTheScope(): void {
		$listener = $this->listener(['geoFences' => [$this->entry('district-north', 4.88, 52.38, 4.92, 52.40)]]);
		$report = $this->report(4.90, 52.39);
		$event = (new QuietWrites())->during(static fn (): ObjectCreatedEvent => new ObjectCreatedEvent($report));

		$listener->handle($event);

		$this->assertTrue($event->isQuiet());
		$this->assertSame([], $this->dispatched);
	}

	public function testACreateInsideTheQuietScopeFiresNothing(): void {
		$listener = $this->listener(['geoFences' => [$this->entry('district-north', 4.88, 52.38, 4.92, 52.40)]]);
		$report = $this->report(4.90, 52.39);
		$event = new ObjectCreatedEvent($report);

		(new QuietWrites())->during(static function () use ($listener, $event): void {
			$listener->handle($event);
		});

		$this->assertSame([], $this->dispatched);
	}
}
