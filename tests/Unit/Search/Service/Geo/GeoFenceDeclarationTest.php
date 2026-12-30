<?php

/**
 * Tests for the geo-fence declaration reader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Geo\GeoFence;
use OCA\OpenRegister\Search\Service\Geo\GeoFenceDeclaration;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-define-a-geo-fence-on-a-schema
 */
class GeoFenceDeclarationTest extends TestCase {
	/**
	 * The object under test.
	 *
	 * @var GeoFenceDeclaration
	 */
	private GeoFenceDeclaration $declaration;

	/**
	 * Build the object under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->declaration = new GeoFenceDeclaration();
	}

	/**
	 * A square of 0.01 by 0.01 degrees in the centre of Amsterdam.
	 *
	 * @return array<string,mixed>
	 */
	private function centreSquare(): array {
		return [
			'type' => 'Polygon',
			'coordinates' => [[[4.89, 52.37], [4.90, 52.37], [4.90, 52.38], [4.89, 52.38], [4.89, 52.37]]],
		];
	}

	/**
	 * A geo-fence is stored with its name polygon and event types.
	 *
	 * @return void
	 */
	public function testAGeoFenceIsStoredWithItsNamePolygonAndEventTypes(): void {
		$fences = $this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'low-emission-zone-centre',
				'property' => 'location',
				'polygon' => $this->centreSquare(),
				'events' => ['create', 'enter', 'exit'],
			]],
		]);

		$this->assertCount(expectedCount: 1, haystack: $fences);
		$this->assertInstanceOf(expected: GeoFence::class, actual: $fences[0]);
		$this->assertSame(expected: 'low-emission-zone-centre', actual: $fences[0]->name);
		$this->assertSame(expected: 'location', actual: $fences[0]->property);
		$this->assertSame(expected: $this->centreSquare(), actual: $fences[0]->polygon);
		$this->assertSame(expected: ['create', 'enter', 'exit'], actual: $fences[0]->eventTypes);
		$this->assertSame(expected: 'low-emission-zone-centre', actual: $fences[0]->boundaryId, message: 'the boundary id defaults to the name');
		$this->assertTrue(condition: $fences[0]->fires('create'));
	}

	/**
	 * A declared boundary id is kept.
	 *
	 * @return void
	 */
	public function testADeclaredBoundaryIdIsKept(): void {
		$fences = $this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'district-north',
				'property' => 'location',
				'boundaryId' => 'wijk-0363-N',
				'polygon' => $this->centreSquare(),
				'events' => ['create'],
			]],
		]);

		$this->assertSame(expected: 'wijk-0363-N', actual: $fences[0]->boundaryId);
		$this->assertFalse(condition: $fences[0]->fires('enter'));
	}

	/**
	 * A schema without geo-fences has none.
	 *
	 * @return void
	 */
	public function testASchemaWithoutGeoFencesHasNone(): void {
		$this->assertSame(expected: [], actual: $this->declaration->fromConfiguration(null));
		$this->assertSame(expected: [], actual: $this->declaration->fromConfiguration(['other' => true]));
	}

	/**
	 * A ring that is not closed is refused naming the geo-fence.
	 *
	 * @return void
	 */
	public function testARingThatIsNotClosedIsRefusedNamingTheGeoFence(): void {
		$open = $this->centreSquare();
		$open['coordinates'][0][4] = [4.89, 52.375];

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Geo-fence "low-emission-zone-centre" has a ring that is not closed.');
		$this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'low-emission-zone-centre',
				'property' => 'location',
				'polygon' => $open,
				'events' => ['create'],
			]],
		]);
	}

	/**
	 * A ring keyed by name is refused as not closed.
	 *
	 * @return void
	 */
	public function testARingKeyedByNameIsRefusedAsNotClosed(): void {
		$keyed = $this->centreSquare();
		$keyed['coordinates'][0] = array_combine(['a', 'b', 'c', 'd', 'e'], $keyed['coordinates'][0]);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Geo-fence "low-emission-zone-centre" has a ring that is not closed.');
		$this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'low-emission-zone-centre',
				'property' => 'location',
				'polygon' => $keyed,
				'events' => ['create'],
			]],
		]);
	}

	/**
	 * A polygon of a hundred square metres or less is refused naming the geo-fence.
	 *
	 * @return void
	 */
	public function testAPolygonOfAHundredSquareMetresOrLessIsRefusedNamingTheGeoFence(): void {
		// About 3.4 by 5.6 metres: roughly 19 m².
		$tiny = [
			'type' => 'Polygon',
			'coordinates' => [[[4.89, 52.37], [4.89005, 52.37], [4.89005, 52.37005], [4.89, 52.37005], [4.89, 52.37]]],
		];

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/^Geo-fence "kiosk" covers \d+ m²; it must be larger than 100 m²\.$/');
		$this->declaration->fromConfiguration([
			'geoFences' => [['name' => 'kiosk', 'property' => 'location', 'polygon' => $tiny, 'events' => ['create']]],
		]);
	}

	/**
	 * An unknown event type is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownEventTypeIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Geo-fence "district-north" declares an unknown event type; use create, enter or exit.');
		$this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'district-north',
				'property' => 'location',
				'polygon' => $this->centreSquare(),
				'events' => ['create', 'linger'],
			]],
		]);
	}

	/**
	 * A geo-fence declared twice is refused.
	 *
	 * @return void
	 */
	public function testAGeoFenceDeclaredTwiceIsRefused(): void {
		$entry = ['name' => 'district-north', 'property' => 'location', 'polygon' => $this->centreSquare(), 'events' => ['create']];

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Geo-fence "district-north" is declared twice.');
		$this->declaration->fromConfiguration(['geoFences' => [$entry, $entry]]);
	}

	/**
	 * A geo-fence without a polygon is refused.
	 *
	 * @return void
	 */
	public function testAGeoFenceWithoutAPolygonIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Geo-fence "district-north" needs a GeoJSON Polygon.');
		$this->declaration->fromConfiguration([
			'geoFences' => [['name' => 'district-north', 'property' => 'location', 'polygon' => ['type' => 'Point'], 'events' => ['create']]],
		]);
	}

	/**
	 * The area of a city square is within a percent of its true area.
	 *
	 * @return void
	 */
	public function testTheAreaOfACitySquareIsWithinAPercentOfItsTrueArea(): void {
		// 0.01° of longitude at 52.375° N is about 678.6 m, 0.01° of latitude about 1112.0 m.
		$area = $this->declaration->ringAreaSquareMetres($this->centreSquare()['coordinates'][0]);

		$this->assertEqualsWithDelta(expected: 754600.0, actual: $area, delta: 7546.0);
	}

	/**
	 * A hole is subtracted from the area.
	 *
	 * @return void
	 */
	public function testAHoleIsSubtractedFromTheArea(): void {
		// The hole leaves less than 100 m² of a 0.0002° square.
		$polygon = [
			'type' => 'Polygon',
			'coordinates' => [
				[[4.89, 52.37], [4.8902, 52.37], [4.8902, 52.3702], [4.89, 52.3702], [4.89, 52.37]],
				[[4.89001, 52.37001], [4.89019, 52.37001], [4.89019, 52.37019], [4.89001, 52.37019], [4.89001, 52.37001]],
			],
		];

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/^Geo-fence "ring" covers/');
		$this->declaration->fromConfiguration([
			'geoFences' => [['name' => 'ring', 'property' => 'location', 'polygon' => $polygon, 'events' => ['create']]],
		]);
	}
}
