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
		$mapper = $this->createMock(SchemaMapperInterface::class);
		if ($configuration instanceof \Throwable) {
			$mapper->method('find')->willThrowException($configuration);
		} else {
			$schema = $this->createMock(Schema::class);
			$schema->method('getConfiguration')->willReturn($configuration);
			$mapper->method('find')->with('reports')->willReturn($schema);
		}

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(function (string $message, array $context) use ($level): void {
				$this->logged[] = [$level, $context['message']];
			});
		}

		return new GeoFenceLocator($mapper, $logger);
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

	public function testItReturnsTheGeoFencesThatFireTheTypeAndContainTheObjectInDeclarationOrder(): void {
		$locator = $this->locator(['geoFences' => [
			$this->entry('district-centre', [4.87, 52.36, 4.91, 52.38]),
			$this->entry('exit-only', [4.87, 52.36, 4.91, 52.38], ['exit']),
			$this->entry('far-away', [5.10, 52.00, 5.12, 52.02]),
			$this->entry('low-emission-zone', [4.89, 52.37, 4.93, 52.39]),
		]]);

		$found = $locator->fencesContaining($this->report(4.90, 52.375), 'create');

		$this->assertSame(['district-centre', 'low-emission-zone'], $this->names($found));
	}

	public function testASchemaWithoutGeoFencesHasNone(): void {
		$this->assertSame([], $this->locator(['other' => true])->fencesContaining($this->report(4.90, 52.375), 'create'));
		$this->assertSame([], $this->logged);
	}

	public function testAnInvalidStoredDeclarationIsLoggedAsAWarningAndHasNone(): void {
		$open = $this->entry('district-centre', [4.87, 52.36, 4.91, 52.38]);
		array_pop($open['polygon']['coordinates'][0]);

		$found = $this->locator(['geoFences' => [$open]])->fencesContaining($this->report(4.90, 52.375), 'create');

		$this->assertSame([], $found);
		$this->assertSame('warning', $this->logged[0][0]);
		$this->assertStringContainsString('district-centre', $this->logged[0][1]);
	}

	public function testASchemaThatCannotBeReadIsLoggedAtDebugAndHasNone(): void {
		$found = $this->locator(new DoesNotExistException('No schema reports'))
			->fencesContaining($this->report(4.90, 52.375), 'create');

		$this->assertSame([], $found);
		$this->assertSame([['debug', 'No schema reports']], $this->logged);
	}

	public function testAnObjectWithoutASchemaHasNone(): void {
		$object = new ObjectEntity();
		$object->setObject(['location' => ['type' => 'Point', 'coordinates' => [4.90, 52.375]]]);

		$this->assertSame([], $this->locator(['geoFences' => []])->fencesContaining($object, 'create'));
	}
}
