<?php

/**
 * Intersection reads a Polygon as one polygon, a MultiPolygon as its parts, anything else as none.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Geo\GeoFilter;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * The polygon normalisation, observed through the intersects and within matches that use it.
 */
final class GeoSpatialPolygonNormalisationTest extends TestCase {

	/**
	 * The evaluator under test.
	 *
	 * @var GeoSpatialEvaluator
	 */
	private GeoSpatialEvaluator $evaluator;

	/**
	 * A fresh evaluator per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->evaluator = new GeoSpatialEvaluator();
	}//end setUp()

	/**
	 * A closed square ring with its south-west corner at the given point.
	 *
	 * @param float $lon  South-west longitude.
	 * @param float $lat  South-west latitude.
	 * @param float $size Side length in degrees.
	 *
	 * @return array<int, array<int, float>>
	 */
	private static function ring(float $lon, float $lat, float $size): array {
		return [[$lon, $lat], [$lon + $size, $lat], [$lon + $size, $lat + $size], [$lon, $lat + $size], [$lon, $lat]];
	}//end ring()

	/**
	 * The predicate: a square around Utrecht.
	 *
	 * @return GeoFilter
	 */
	private function aroundUtrecht(): GeoFilter {
		return GeoFilter::fromIntersectsGeometry(['type' => 'Polygon', 'coordinates' => [self::ring(5.0, 52.0, 0.2)]]);
	}//end aroundUtrecht()

	/**
	 * A Polygon row is one polygon: it intersects when its single ring overlaps.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-polygon-input-is-wrapped-as-a-single-element-list
	 */
	public function testAPolygonIsReadAsOnePolygon(): void {
		$this->assertTrue($this->evaluator->matches(['type' => 'Polygon', 'coordinates' => [self::ring(5.1, 52.1, 0.2)]], $this->aroundUtrecht()));
		$this->assertFalse($this->evaluator->matches(['type' => 'Polygon', 'coordinates' => [self::ring(6.0, 53.0, 0.2)]], $this->aroundUtrecht()));
	}//end testAPolygonIsReadAsOnePolygon()

	/**
	 * A MultiPolygon is read part by part: a far first part does not hide an overlapping second one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-multipolygon-input-is-passed-through
	 */
	public function testAMultiPolygonIsReadPartByPart(): void {
		$farThenNear = ['type' => 'MultiPolygon', 'coordinates' => [[self::ring(6.0, 53.0, 0.2)], [self::ring(5.1, 52.1, 0.2)]]];
		$bothFar     = ['type' => 'MultiPolygon', 'coordinates' => [[self::ring(6.0, 53.0, 0.2)], [self::ring(7.0, 50.0, 0.2)]]];

		$this->assertTrue($this->evaluator->matches($farThenNear, $this->aroundUtrecht()), 'the second part overlaps');
		$this->assertFalse($this->evaluator->matches($bothFar, $this->aroundUtrecht()));

		// The same reading on the predicate side: a point inside the second part is within.
		$within = GeoFilter::fromWithinGeometry($farThenNear);
		$this->assertTrue($this->evaluator->matches(['type' => 'Point', 'coordinates' => [5.2, 52.2]], $within));
	}//end testAMultiPolygonIsReadPartByPart()

	/**
	 * A LineString, an unknown type or a geometry without a type yields no polygon: no match, no error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-unsupported-geometry-types-yield-an-empty-list
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-geometry-without-a-type-field-yields-an-empty-list
	 */
	public function testAnythingElseYieldsNoPolygonAndNoMatch(): void {
		$overlapping = self::ring(5.1, 52.1, 0.2);

		$this->assertFalse($this->evaluator->matches(['type' => 'LineString', 'coordinates' => $overlapping], $this->aroundUtrecht()));
		$this->assertFalse($this->evaluator->matches(['type' => 'GeometryCollection', 'coordinates' => [$overlapping]], $this->aroundUtrecht()));
		$this->assertFalse($this->evaluator->matches(['coordinates' => [$overlapping]], $this->aroundUtrecht()));
	}//end testAnythingElseYieldsNoPolygonAndNoMatch()
}//end class
