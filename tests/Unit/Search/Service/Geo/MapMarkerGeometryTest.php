<?php

declare(strict_types=1);

/**
 * MapMarkerGeometry Unit Tests.
 *
 * A map marker's id, label and position from a GeoJSON feature and its source row.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Geo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\MapMarkerGeometry;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MapMarkerGeometry.
 */
class MapMarkerGeometryTest extends TestCase {

	/**
	 * The row's id wins over its `@self` id and the feature's, and is returned as a string.
	 *
	 * @return void
	 */
	public function testIdPrecedence(): void {
		$geometry = new MapMarkerGeometry();
		$feature  = ['id' => 'f-1'];

		$this->assertSame('7', $geometry->markerIdentity(['id' => 7, '@self' => ['id' => 's-1']], $feature)['id']);
		$this->assertSame('s-1', $geometry->markerIdentity(['@self' => ['id' => 's-1']], $feature)['id']);
		$this->assertSame('f-1', $geometry->markerIdentity([], $feature)['id']);
		$this->assertSame(['id' => null, 'label' => ''], $geometry->markerIdentity([], []));
	}//end testIdPrecedence()

	/**
	 * The label prefers `@self` name and title, then the row's name, title, naam and titel, then the id.
	 *
	 * @return void
	 */
	public function testLabelPrecedence(): void {
		$geometry = new MapMarkerGeometry();

		$this->assertSame('Self name', $geometry->markerIdentity(['@self' => ['name' => 'Self name', 'title' => 'T'], 'name' => 'Row'], [])['label']);
		$this->assertSame('Self title', $geometry->markerIdentity(['@self' => ['name' => '', 'title' => 'Self title'], 'name' => 'Row'], [])['label']);
		$this->assertSame('Row title', $geometry->markerIdentity(['title' => 'Row title', 'naam' => 'Naam'], [])['label']);
		$this->assertSame('Titel', $geometry->markerIdentity(['name' => ['nl' => 'x'], 'titel' => 'Titel'], [])['label']);
		$this->assertSame('0', $geometry->markerIdentity(['name' => 0], [])['label']);
		$this->assertSame('42', $geometry->markerIdentity(['id' => 42, 'name' => null], [])['label']);
	}//end testLabelPrecedence()

	/**
	 * A point's [lon, lat] becomes lat and lng.
	 *
	 * @return void
	 */
	public function testAPointBecomesLatAndLng(): void {
		$this->assertSame(
			['lat' => 52.37, 'lng' => 4.89],
			(new MapMarkerGeometry())->representativeLatLng(['type' => 'Point', 'coordinates' => [4.89, 52.37]])
		);
	}//end testAPointBecomesLatAndLng()

	/**
	 * A line, polygon or multipolygon is represented by its first vertex; numeric strings are accepted.
	 *
	 * @return void
	 */
	public function testNestedGeometriesUseTheFirstVertex(): void {
		$geometry = new MapMarkerGeometry();
		$expected = ['lat' => 52.0, 'lng' => 5.0];

		$this->assertSame($expected, $geometry->representativeLatLng(['coordinates' => [[5, 52], [6, 53]]]));
		$this->assertSame($expected, $geometry->representativeLatLng(['coordinates' => [[[5, 52], [6, 53], [5, 52]]]]));
		$this->assertSame($expected, $geometry->representativeLatLng(['coordinates' => [[[['5', '52'], [6, 53]]]]]));
	}//end testNestedGeometriesUseTheFirstVertex()

	/**
	 * Missing, malformed, non-numeric and too deeply nested coordinates give no position.
	 *
	 * @return void
	 */
	public function testUnusableCoordinates(): void {
		$geometry = new MapMarkerGeometry();

		$this->assertNull($geometry->representativeLatLng([]));
		$this->assertNull($geometry->representativeLatLng(['coordinates' => 'POINT(5 52)']));
		$this->assertNull($geometry->representativeLatLng(['coordinates' => [5]]));
		$this->assertNull($geometry->representativeLatLng(['coordinates' => ['a', 'b']]));
		$this->assertNull($geometry->representativeLatLng(['coordinates' => []]));
		$this->assertNull($geometry->representativeLatLng(['coordinates' => [[[[[[5, 52]]]]]]]));
	}//end testUnusableCoordinates()
}//end class
