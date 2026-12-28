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
	private GeoFenceDeclaration $declaration;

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

	public function testAGeoFenceIsStoredWithItsNamePolygonAndEventTypes(): void {
		$fences = $this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'low-emission-zone-centre',
				'property' => 'location',
				'polygon' => $this->centreSquare(),
				'events' => ['create', 'enter', 'exit'],
			]],
		]);

		$this->assertCount(1, $fences);
		$this->assertInstanceOf(GeoFence::class, $fences[0]);
		$this->assertSame('low-emission-zone-centre', $fences[0]->name);
		$this->assertSame('location', $fences[0]->property);
		$this->assertSame($this->centreSquare(), $fences[0]->polygon);
		$this->assertSame(['create', 'enter', 'exit'], $fences[0]->eventTypes);
		$this->assertSame('low-emission-zone-centre', $fences[0]->boundaryId, 'the boundary id defaults to the name');
		$this->assertTrue($fences[0]->fires('create'));
	}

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

		$this->assertSame('wijk-0363-N', $fences[0]->boundaryId);
		$this->assertFalse($fences[0]->fires('enter'));
	}

	public function testASchemaWithoutGeoFencesHasNone(): void {
		$this->assertSame([], $this->declaration->fromConfiguration(null));
		$this->assertSame([], $this->declaration->fromConfiguration(['other' => true]));
	}

	public function testARingThatIsNotClosedIsRefusedNamingTheGeoFence(): void {
		$open = $this->centreSquare();
		$open['coordinates'][0][4] = [4.89, 52.375];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Geo-fence "low-emission-zone-centre" has a ring that is not closed.');
		$this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'low-emission-zone-centre',
				'property' => 'location',
				'polygon' => $open,
				'events' => ['create'],
			]],
		]);
	}

	public function testARingKeyedByNameIsRefusedAsNotClosed(): void {
		$keyed = $this->centreSquare();
		$keyed['coordinates'][0] = array_combine(['a', 'b', 'c', 'd', 'e'], $keyed['coordinates'][0]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Geo-fence "low-emission-zone-centre" has a ring that is not closed.');
		$this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'low-emission-zone-centre',
				'property' => 'location',
				'polygon' => $keyed,
				'events' => ['create'],
			]],
		]);
	}

	public function testAPolygonOfAHundredSquareMetresOrLessIsRefusedNamingTheGeoFence(): void {
		// About 3.4 by 5.6 metres: roughly 19 m².
		$tiny = [
			'type' => 'Polygon',
			'coordinates' => [[[4.89, 52.37], [4.89005, 52.37], [4.89005, 52.37005], [4.89, 52.37005], [4.89, 52.37]]],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageMatches('/^Geo-fence "kiosk" covers \d+ m²; it must be larger than 100 m²\.$/');
		$this->declaration->fromConfiguration([
			'geoFences' => [['name' => 'kiosk', 'property' => 'location', 'polygon' => $tiny, 'events' => ['create']]],
		]);
	}

	public function testAnUnknownEventTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Geo-fence "district-north" declares an unknown event type; use create, enter or exit.');
		$this->declaration->fromConfiguration([
			'geoFences' => [[
				'name' => 'district-north',
				'property' => 'location',
				'polygon' => $this->centreSquare(),
				'events' => ['create', 'linger'],
			]],
		]);
	}

	public function testAGeoFenceDeclaredTwiceIsRefused(): void {
		$entry = ['name' => 'district-north', 'property' => 'location', 'polygon' => $this->centreSquare(), 'events' => ['create']];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Geo-fence "district-north" is declared twice.');
		$this->declaration->fromConfiguration(['geoFences' => [$entry, $entry]]);
	}

	public function testAGeoFenceWithoutAPolygonIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Geo-fence "district-north" needs a GeoJSON Polygon.');
		$this->declaration->fromConfiguration([
			'geoFences' => [['name' => 'district-north', 'property' => 'location', 'polygon' => ['type' => 'Point'], 'events' => ['create']]],
		]);
	}

	public function testTheAreaOfACitySquareIsWithinAPercentOfItsTrueArea(): void {
		// 0.01° of longitude at 52.375° N is about 678.6 m, 0.01° of latitude about 1112.0 m.
		$area = $this->declaration->ringAreaSquareMetres($this->centreSquare()['coordinates'][0]);

		$this->assertEqualsWithDelta(754600.0, $area, 7546.0);
	}

	public function testAHoleIsSubtractedFromTheArea(): void {
		// The hole leaves less than 100 m² of a 0.0002° square.
		$polygon = [
			'type' => 'Polygon',
			'coordinates' => [
				[[4.89, 52.37], [4.8902, 52.37], [4.8902, 52.3702], [4.89, 52.3702], [4.89, 52.37]],
				[[4.89001, 52.37001], [4.89019, 52.37001], [4.89019, 52.37019], [4.89001, 52.37019], [4.89001, 52.37001]],
			],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessageMatches('/^Geo-fence "ring" covers/');
		$this->declaration->fromConfiguration([
			'geoFences' => [['name' => 'ring', 'property' => 'location', 'polygon' => $polygon, 'events' => ['create']]],
		]);
	}
}
