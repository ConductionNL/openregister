<?php

/**
 * Unit tests for GeoFeatureCollectionBuilder — WFS / GeoJSON feature output.
 *
 * Closes geo-metadata-kaart REQ-GEO-008: objects -> GeoJSON
 * FeatureCollection, field selection, WFS GetFeature envelope with
 * maxFeatures cap, and geodesic `_area_m2`.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\FeatureShape;
use OCA\OpenRegister\Search\Service\Geo\GeoFeatureCollectionBuilder;
use OCA\OpenRegister\Search\Service\Geo\GetFeatureRequest;
use PHPUnit\Framework\TestCase;

class GeoFeatureCollectionBuilderTest extends TestCase {

	private GeoFeatureCollectionBuilder $builder;

	protected function setUp(): void {
		parent::setUp();
		$this->builder = new GeoFeatureCollectionBuilder();
	}//end setUp()

	private function pointRows(): array {
		return [
			['id' => 1, 'title' => 'A', 'status' => 'open', 'locatie' => ['type' => 'Point', 'coordinates' => [5.1, 52.0]]],
			['id' => 2, 'title' => 'B', 'status' => 'done', 'locatie' => ['type' => 'Point', 'coordinates' => [4.9, 52.3]]],
			['id' => 3, 'title' => 'C', 'status' => 'open'],
		];
	}//end pointRows()

	public function testBuildsFeatureCollection(): void {
		$fc = $this->builder->buildFeatureCollection($this->pointRows());
		$this->assertSame('FeatureCollection', $fc['type']);
		// Row 3 has no geometry -> skipped.
		$this->assertCount(2, $fc['features']);
		$this->assertSame('Feature', $fc['features'][0]['type']);
		$this->assertSame([5.1, 52.0], $fc['features'][0]['geometry']['coordinates']);
		$this->assertSame(1, $fc['features'][0]['id']);
		// Geometry property is not duplicated into properties.
		$this->assertArrayNotHasKey('locatie', $fc['features'][0]['properties']);
		$this->assertSame('A', $fc['features'][0]['properties']['title']);
	}//end testBuildsFeatureCollection()

	public function testFieldAllowListKeepsGeometry(): void {
		$fc = $this->builder->buildFeatureCollection($this->pointRows(), new FeatureShape(fields: ['title']));
		$props = $fc['features'][0]['properties'];
		$this->assertArrayHasKey('title', $props);
		$this->assertArrayNotHasKey('status', $props);
		// Geometry always retained regardless of _fields.
		$this->assertArrayHasKey('geometry', $fc['features'][0]);
	}//end testFieldAllowListKeepsGeometry()

	public function testWfsResponseHasNumberReturned(): void {
		$resp = $this->builder->buildWfsResponse($this->pointRows());
		$this->assertSame('FeatureCollection', $resp['type']);
		$this->assertSame(2, $resp['numberReturned']);
	}//end testWfsResponseHasNumberReturned()

	public function testWfsMaxFeaturesCap(): void {
		$resp = $this->builder->buildWfsResponse($this->pointRows(), new GetFeatureRequest(maxFeatures: 1));
		$this->assertCount(1, $resp['features']);
		$this->assertSame(1, $resp['numberReturned']);
	}//end testWfsMaxFeaturesCap()

	public function testPolygonAreaIncluded(): void {
		// ~1km x ~1km square near Amsterdam.
		$rows = [
			[
				'id' => 10,
				'title' => 'Gebied',
				'grenzen' => [
					'type' => 'Polygon',
					'coordinates' => [[[4.90, 52.36], [4.9147, 52.36], [4.9147, 52.369], [4.90, 52.369], [4.90, 52.36]]],
				],
			],
		];

		$fc = $this->builder->buildFeatureCollection($rows, new FeatureShape(includeArea: true));
		$area = $fc['features'][0]['properties']['_area_m2'];
		$this->assertIsFloat($area);
		// Roughly a square kilometre — within an order of magnitude.
		$this->assertGreaterThan(500000, $area);
		$this->assertLessThan(2000000, $area);
	}//end testPolygonAreaIncluded()

	/**
	 * The area follows the earth's curvature: a 0.0147 by 0.009 degree cell at
	 * 52.36 N is R^2 * dLon * (sin(lat2) - sin(lat1)) on the sphere, about
	 * 998,880 m2. Treating degrees as a flat grid would give about 1.64 km2.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-export-polygons-with-area-calculations
	 */
	public function testPolygonAreaIsGeodesicNotPlanar(): void {
		$rows = [
			[
				'id' => 11,
				'grenzen' => [
					'type' => 'Polygon',
					'coordinates' => [[[4.90, 52.36], [4.9147, 52.36], [4.9147, 52.369], [4.90, 52.369], [4.90, 52.36]]],
				],
			],
		];

		$radius = 6371008.8;
		$expected = $radius * $radius * deg2rad(0.0147) * (sin(deg2rad(52.369)) - sin(deg2rad(52.36)));

		$fc = $this->builder->buildFeatureCollection($rows, new FeatureShape(includeArea: true));
		$this->assertEqualsWithDelta($expected, $fc['features'][0]['properties']['_area_m2'], $expected * 0.001);
		$this->assertEqualsWithDelta($expected, $this->builder->geodesicAreaM2($rows[0]['grenzen']), $expected * 0.001);

		// The same cell nearer the equator is larger: the area depends on latitude.
		$equator = ['type' => 'Polygon', 'coordinates' => [[[4.90, 0.0], [4.9147, 0.0], [4.9147, 0.009], [4.90, 0.009], [4.90, 0.0]]]];
		$this->assertGreaterThan($expected * 1.5, $this->builder->geodesicAreaM2($equator));
	}//end testPolygonAreaIsGeodesicNotPlanar()

	public function testGeodesicAreaNullForNonPolygon(): void {
		$this->assertNull($this->builder->geodesicAreaM2(['type' => 'Point', 'coordinates' => [5, 52]]));
	}//end testGeodesicAreaNullForNonPolygon()

	public function testEmptyRowsYieldEmptyCollection(): void {
		$fc = $this->builder->buildFeatureCollection([]);
		$this->assertSame([], $fc['features']);
	}//end testEmptyRowsYieldEmptyCollection()
}//end class
