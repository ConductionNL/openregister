<?php

/**
 * A near filter on an object listing returns each row's distance, nearest first unless the caller sorts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-req-geo-004-filter-objects-within-radius-of-a-point
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\GeoServices;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use OCA\OpenRegister\Search\Service\Geo\SpatialFilter;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests the near-filter ordering of the object listing, with the real parser and evaluator.
 */
class ObjectsControllerGeoNearestTest extends TestCase {

	/**
	 * Three rows: one 333 m from the centre, one without a point, one 111 m from it, and one 2 km away.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int}
	 */
	private function listing(): array {
		return [
			'results' => [
				['id' => 'far', 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.093]]],
				['id' => 'none', 'title' => 'no geometry'],
				['id' => 'near', 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.091]]],
				['id' => 'outside', 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.108]]],
			],
			'total' => 4,
		];
	}

	/**
	 * The listing run through the controller's geo post-filter.
	 *
	 * @param array<string, mixed> $params The query params.
	 *
	 * @return array<string, mixed>
	 */
	private function filtered(array $params): array {
		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$filter = new SpatialFilter(parser: new GeoFilterParser(), applier: new GeoFilterApplier(new GeoSpatialEvaluator()));
		$reflection->getProperty('geo')->setValue($controller, new GeoServices(spatialFilter: $filter, pdokGeocoder: null));

		return $reflection->getMethod('applyGeoQueryFilters')->invoke($controller, $params, $this->listing());
	}

	/**
	 * Without `_order` the rows within the radius come nearest first, each with its distance in metres.
	 *
	 * @return void
	 */
	public function testANearFilterListsTheNearestFirstWithItsDistance(): void {
		$result = $this->filtered(params: ['geo' => ['near' => '5.12,52.09', 'radius' => '500']]);

		$this->assertSame(['near', 'far'], array_column($result['results'], 'id'));
		$this->assertEqualsWithDelta(111.2, $result['results'][0]['_geo_distance'], 0.1);
		$this->assertEqualsWithDelta(333.6, $result['results'][1]['_geo_distance'], 0.1);
		$this->assertSame(2, $result['total']);
	}//end testANearFilterListsTheNearestFirstWithItsDistance()

	/**
	 * A caller that names its own `_order` keeps the listing's order and gets no distance added.
	 *
	 * @return void
	 */
	public function testACallerSortKeepsTheListingOrder(): void {
		$result = $this->filtered(params: ['geo.near' => '5.12,52.09', 'geo.radius' => '500', '_order' => ['title' => 'asc']]);

		$this->assertSame(['far', 'near'], array_column($result['results'], 'id'));
		$this->assertArrayNotHasKey('_geo_distance', $result['results'][0]);
	}//end testACallerSortKeepsTheListingOrder()

	/**
	 * A bounding box alone adds no distance and keeps the listing's order.
	 *
	 * @return void
	 */
	public function testABoundingBoxAddsNoDistance(): void {
		$result = $this->filtered(params: ['geo.bbox' => '5.10,52.05,5.15,52.10']);

		$this->assertSame(['far', 'near'], array_column($result['results'], 'id'));
		$this->assertArrayNotHasKey('_geo_distance', $result['results'][0]);
	}//end testABoundingBoxAddsNoDistance()
}//end class
