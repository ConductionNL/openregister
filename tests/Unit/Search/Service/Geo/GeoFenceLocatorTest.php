<?php

/**
 * The geo-fence locator finds the geo-fences of an object's schema that contain it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Service\Geo\GeoFence;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceLocator;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
 */
class GeoFenceLocatorTest extends TestCase {
	/** @var list<array{string, string}> */
	private array $logged = [];

	/**
	 * A locator whose mapper answers the schema `reports` with a configuration, or throws.
	 *
	 * @param array<string,mixed>|\Throwable|null $configuration The schema's configuration, or the lookup's failure.
	 *
	 * @return GeoFenceLocator
	 */
	private function locator(array|\Throwable|null $configuration): GeoFenceLocator {
		$mapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		if ($configuration instanceof \Throwable) {
			$mapper->method('find')->willThrowException($configuration);
		} else {
			$schema = $this->createMock(originalClassName: Schema::class);
			$schema->method('getConfiguration')->willReturn($configuration);
			$mapper->method('find')->with('reports')->willReturn($schema);
		}

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		foreach (['debug', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(function (string $message, array $context) use ($level): void {
				$this->logged[] = [$level, $context['message']];
			});
		}

		return new GeoFenceLocator(schemaMapper: $mapper, logger: $logger);
	}

	/**
	 * A geo-fence entry over a lon/lat box.
	 *
	 * @param string       $name   Its name.
	 * @param list<float>  $box    West, south, east and north.
	 * @param list<string> $events Its event types.
	 *
	 * @return array<string,mixed>
	 */
	private function entry(string $name, array $box, array $events = ['create']): array {
		[$west, $south, $east, $north] = $box;
		return [
			'name' => $name,
			'property' => 'location',
			'polygon' => [
				'type' => 'Polygon',
				'coordinates' => [[[$west, $south], [$east, $south], [$east, $north], [$west, $north], [$west, $south]]],
			],
			'events' => $events,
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
		$object->setObject(['location' => ['type' => 'Point', 'coordinates' => [$lon, $lat]]]);
		return $object;
	}

	/**
	 * The names of a list of geo-fences.
	 *
	 * @param list<GeoFence> $fences The geo-fences.
	 *
	 * @return list<string>
	 */
	private function names(array $fences): array {
		return array_map(static fn (GeoFence $fence): string => $fence->name, $fences);
	}

	/**
	 * It returns the geo-fences that fire the type and contain the object in declaration order.
	 *
	 * @return void
	 */
	public function testItReturnsTheGeoFencesThatFireTheTypeAndContainTheObjectInDeclarationOrder(): void {
		$locator = $this->locator(configuration: ['geoFences' => [
			$this->entry(name: 'district-centre', box: [4.87, 52.36, 4.91, 52.38]),
			$this->entry(name: 'exit-only', box: [4.87, 52.36, 4.91, 52.38], events: ['exit']),
			$this->entry(name: 'far-away', box: [5.10, 52.00, 5.12, 52.02]),
			$this->entry(name: 'low-emission-zone', box: [4.89, 52.37, 4.93, 52.39]),
		]]);

		$found = $locator->fencesContaining($this->report(lon: 4.90, lat: 52.375), 'create');

		$this->assertSame(expected: ['district-centre', 'low-emission-zone'], actual: $this->names(fences: $found));
	}

	/**
	 * A schema without geo-fences has none.
	 *
	 * @return void
	 */
	public function testASchemaWithoutGeoFencesHasNone(): void {
		$locator = $this->locator(configuration: ['other' => true]);
		$this->assertSame(expected: [], actual: $locator->fencesContaining($this->report(lon: 4.90, lat: 52.375), 'create'));
		$this->assertSame(expected: [], actual: $this->logged);
	}

	/**
	 * An invalid stored declaration is logged as a warning and has none.
	 *
	 * @return void
	 */
	public function testAnInvalidStoredDeclarationIsLoggedAsAWarningAndHasNone(): void {
		$open = $this->entry(name: 'district-centre', box: [4.87, 52.36, 4.91, 52.38]);
		array_pop($open['polygon']['coordinates'][0]);

		$found = $this->locator(configuration: ['geoFences' => [$open]])->fencesContaining($this->report(lon: 4.90, lat: 52.375), 'create');

		$this->assertSame(expected: [], actual: $found);
		$this->assertSame(expected: 'warning', actual: $this->logged[0][0]);
		$this->assertStringContainsString(needle: 'district-centre', haystack: $this->logged[0][1]);
	}

	/**
	 * A schema that cannot be read is logged at debug and has none.
	 *
	 * @return void
	 */
	public function testASchemaThatCannotBeReadIsLoggedAtDebugAndHasNone(): void {
		$found = $this->locator(configuration: new DoesNotExistException('No schema reports'))
			->fencesContaining($this->report(lon: 4.90, lat: 52.375), 'create');

		$this->assertSame(expected: [], actual: $found);
		$this->assertSame(expected: [['debug', 'No schema reports']], actual: $this->logged);
	}

	/**
	 * An object without a schema has none.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaHasNone(): void {
		$object = new ObjectEntity();
		$object->setObject(['location' => ['type' => 'Point', 'coordinates' => [4.90, 52.375]]]);

		$this->assertSame(expected: [], actual: $this->locator(configuration: ['geoFences' => []])->fencesContaining($object, 'create'));
	}
}
