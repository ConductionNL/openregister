<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Search\Service\Geo\FeatureShape;
use OCA\OpenRegister\Search\Service\Geo\GeoFeatureCollectionBuilder;
use OCA\OpenRegister\Service\ObjectSource\TablesObjectQuery;
use PHPUnit\Framework\TestCase;

/**
 * Two public read helpers no test naming their class called directly:
 * GeoFeatureCollectionBuilder::collect (skips non-array rows and rows without a geometry,
 * features listed from zero) and TablesObjectQuery::page (offset and limit from the query,
 * the default limit otherwise).
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class SmallReadHelpersDirectTest extends TestCase {

	public function testCollectSkipsRowsWithoutAGeometryAndListsFromZero(): void {
		$point = ['type' => 'Point', 'coordinates' => [4.9, 52.37]];
		$rows = [
			'first'  => 'not a row',
			'second' => ['id' => 'a', 'name' => 'No place'],
			'third'  => ['id' => 'b', 'name' => 'Dam', 'location' => $point],
			'fourth' => 42,
		];

		$collection = (new GeoFeatureCollectionBuilder())->collect($rows, new FeatureShape('location'));

		$this->assertSame('FeatureCollection', $collection['type']);
		$this->assertSame([0], array_keys($collection['features']));
		$this->assertSame($point, $collection['features'][0]['geometry']);
		$this->assertSame($collection, (new GeoFeatureCollectionBuilder())->buildFeatureCollection($rows, new FeatureShape('location')));
	}//end testCollectSkipsRowsWithoutAGeometryAndListsFromZero()

	public function testCollectOfNothingIsAnEmptyCollection(): void {
		$this->assertSame(['type' => 'FeatureCollection', 'features' => []], (new GeoFeatureCollectionBuilder())->collect([], new FeatureShape()));
	}//end testCollectOfNothingIsAnEmptyCollection()

	public function testPageTakesOffsetAndLimitFromTheQuery(): void {
		$objects = ['a', 'b', 'c', 'd', 'e'];

		$this->assertSame(['c', 'd'], (new TablesObjectQuery(['offset' => '2', 'limit' => 2]))->page($objects, 30));
		$this->assertSame(['a', 'b', 'c'], (new TablesObjectQuery([]))->page($objects, 3));
		$this->assertSame(['e'], (new TablesObjectQuery(['offset' => 4]))->page($objects, 3));
		$this->assertSame([], (new TablesObjectQuery(['offset' => 9]))->page($objects, 3));
	}//end testPageTakesOffsetAndLimitFromTheQuery()
}//end class
