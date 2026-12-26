<?php

/**
 * Unit test for the identity and position of a map marker.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\MapMarkerGeometry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A marker takes its id from the row, its metadata or the feature, and its label from the
 * first filled name or title; its position is the first coordinate pair of the geometry.
 */
#[CoversClass(MapMarkerGeometry::class)]
class MapMarkerGeometryTest extends TestCase {

	/**
	 * The row id wins, and the metadata name is the label.
	 *
	 * @return void
	 */
	public function testRowIdAndMetadataName(): void {
		$identity = (new MapMarkerGeometry())->markerIdentity(
			row: ['id' => 42, 'naam' => 'Stadhuis', '@self' => ['id' => 'self-id', 'name' => 'Raadhuis']],
			feature: ['id' => 'feature-id']
		);

		$this->assertSame(['id' => '42', 'label' => 'Raadhuis'], $identity);
	}//end testRowIdAndMetadataName()

	/**
	 * Without a row id the metadata id, then the feature id, is used; an empty title is skipped.
	 *
	 * @return void
	 */
	public function testIdFallsBackAndLabelSkipsEmptyValues(): void {
		$geometry = new MapMarkerGeometry();

		$this->assertSame(
			['id' => 'self-id', 'label' => 'Bibliotheek'],
			$geometry->markerIdentity(row: ['@self' => ['id' => 'self-id', 'name' => ''], 'title' => '', 'naam' => 'Bibliotheek'], feature: [])
		);
		$this->assertSame(
			['id' => 'feature-id', 'label' => 'feature-id'],
			$geometry->markerIdentity(row: ['titel' => ['not', 'scalar']], feature: ['id' => 'feature-id'])
		);
		$this->assertSame(['id' => null, 'label' => ''], $geometry->markerIdentity(row: [], feature: []));
	}//end testIdFallsBackAndLabelSkipsEmptyValues()

	/**
	 * A point gives its own position, as latitude and longitude.
	 *
	 * @return void
	 */
	public function testPointPosition(): void {
		$this->assertSame(
			['lat' => 52.37, 'lng' => 4.89],
			(new MapMarkerGeometry())->representativeLatLng(geometry: ['type' => 'Point', 'coordinates' => [4.89, 52.37]])
		);
	}//end testPointPosition()

	/**
	 * A polygon gives the first position of its first ring, and numeric strings are accepted.
	 *
	 * @return void
	 */
	public function testNestedGeometryGivesItsFirstPosition(): void {
		$polygon = ['type' => 'Polygon', 'coordinates' => [[['5.1', '52.1'], [5.2, 52.2], [5.1, 52.1]]]];

		$this->assertSame(['lat' => 52.1, 'lng' => 5.1], (new MapMarkerGeometry())->representativeLatLng(geometry: $polygon));
	}//end testNestedGeometryGivesItsFirstPosition()

	/**
	 * Missing or non-numeric coordinates give no position.
	 *
	 * @return void
	 */
	public function testInvalidCoordinatesGiveNoPosition(): void {
		$geometry = new MapMarkerGeometry();

		$this->assertNull($geometry->representativeLatLng(geometry: []));
		$this->assertNull($geometry->representativeLatLng(geometry: ['coordinates' => 'x']));
		$this->assertNull($geometry->representativeLatLng(geometry: ['coordinates' => [4.89]]));
		$this->assertNull($geometry->representativeLatLng(geometry: ['coordinates' => ['oost', 'west']]));
	}//end testInvalidCoordinatesGiveNoPosition()
}//end class
