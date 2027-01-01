<?php

/**
 * A spatial listing pages correctly
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geo-004-spatial-queries-in-the-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\GeoListingParams;
use OCA\OpenRegister\Controller\Support\GeoServices;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use OCA\OpenRegister\Search\Service\Geo\SpatialFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A page of a spatial listing is cut after the spatial filter, so it is full and `total` counts every object inside.
 */
#[CoversClass(ObjectsController::class)]
#[CoversClass(GeoListingParams::class)]
#[UsesClass(GeoServices::class)]
#[UsesClass(SpatialFilter::class)]
#[UsesClass(GeoFilterParser::class)]
#[UsesClass(GeoFilterApplier::class)]
#[UsesClass(GeoSpatialEvaluator::class)]
class ObjectsControllerGeoPagingTest extends TestCase {

	/**
	 * The listing of a request, as the controller answers it over rows the search returned unpaged.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param int                  $inside How many objects lie inside the radius.
	 * @param int                  $outside How many lie outside.
	 *
	 * @return array<string, mixed> The listing envelope.
	 */
	private function listed(array $params, int $inside, int $outside): array {
		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$filter = new SpatialFilter(parser: new GeoFilterParser(), applier: new GeoFilterApplier(evaluator: new GeoSpatialEvaluator()));
		$reflection->getProperty('geo')->setValue($controller, new GeoServices(spatialFilter: $filter, pdokGeocoder: null));

		$rows = [];
		for ($i = 0; $i < $outside; $i++) {
			$rows[] = ['id' => 'far-' . $i, 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.150]]];
		}

		for ($i = 0; $i < $inside; $i++) {
			$rows[] = ['id' => 'near-' . $i, 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.091]]];
		}

		$result = $reflection->getMethod('applyGeoQueryFilters')->invoke($controller, $params, ['results' => $rows, 'total' => count($rows)]);

		return $reflection->getMethod('withGeoPage')->invoke($controller, $params, $result);
	}//end listed()

	/**
	 * 50 objects inside and 50 outside: a page of 20 is full and the total is 50.
	 *
	 * @return void
	 */
	public function testAPageOfASpatialListingIsFull(): void {
		$result = $this->listed(params: ['geo.near' => '5.12,52.09', 'geo.radius' => '1000', '_limit' => '20'], inside: 50, outside: 50);

		$this->assertCount(expectedCount: 20, haystack: $result['results']);
		$this->assertSame(expected: 50, actual: $result['total']);
		$this->assertSame(expected: 3, actual: $result['pages']);
		$this->assertSame(expected: 20, actual: $result['limit']);
		$this->assertSame(expected: 0, actual: $result['offset']);
		$this->assertSame(expected: 1, actual: $result['page']);
		$this->assertStringStartsWith(prefix: 'near-', string: $result['results'][0]['id']);
	}//end testAPageOfASpatialListingIsFull()

	/**
	 * The last page holds what is left, and a page past the end is empty with the total unchanged.
	 *
	 * @return void
	 */
	public function testTheLastPageHoldsTheRest(): void {
		$params = ['geo.near' => '5.12,52.09', 'geo.radius' => '1000', '_limit' => '20'];

		$last = $this->listed(params: $params + ['_page' => '3'], inside: 50, outside: 50);
		$this->assertCount(expectedCount: 10, haystack: $last['results']);
		$this->assertSame(expected: 3, actual: $last['page']);
		$this->assertSame(expected: 40, actual: $last['offset']);

		$past = $this->listed(params: $params + ['_page' => '9'], inside: 50, outside: 50);
		$this->assertSame(expected: [], actual: $past['results']);
		$this->assertSame(expected: 50, actual: $past['total']);
	}//end testTheLastPageHoldsTheRest()

	/**
	 * An offset gives the page, and the default page size is 20.
	 *
	 * @return void
	 */
	public function testAnOffsetGivesThePageAndTheDefaultSizeApplies(): void {
		$near = ['geo.near' => '5.12,52.09', 'geo.radius' => '1000'];
		$byOffset = $this->listed(params: $near + ['_limit' => '10', '_offset' => '20'], inside: 50, outside: 0);
		$this->assertCount(expectedCount: 10, haystack: $byOffset['results']);
		$this->assertSame(expected: 3, actual: $byOffset['page']);

		$byDefault = $this->listed(params: $near, inside: 50, outside: 0);
		$this->assertCount(expectedCount: 20, haystack: $byDefault['results']);
	}//end testAnOffsetGivesThePageAndTheDefaultSizeApplies()

	/**
	 * A request without a spatial filter is left as the search paged it.
	 *
	 * @return void
	 */
	public function testAListingWithoutASpatialFilterIsLeftAlone(): void {
		$result = $this->listed(params: ['_limit' => '20'], inside: 5, outside: 5);

		$this->assertCount(expectedCount: 10, haystack: $result['results']);
		$this->assertArrayNotHasKey(key: 'pages', array: $result);
	}//end testAListingWithoutASpatialFilterIsLeftAlone()

	/**
	 * The search query of a spatial listing asks for every row; any other listing keeps its paging.
	 *
	 * @return void
	 */
	public function testTheSearchOfASpatialListingIsUnpaged(): void {
		$geo = new GeoListingParams();

		$query = ['status' => 'open', '_limit' => 20, '_offset' => 40, '_page' => 3];
		$this->assertSame(expected: ['status' => 'open', '_limit' => 0], actual: $geo->unpaged(query: $query));
		$this->assertSame(expected: ['limit' => 1000, 'offset' => 0, 'page' => 1], actual: $geo->windowOf(params: ['_limit' => '99999']));
		$this->assertSame(expected: ['limit' => 0, 'offset' => 0, 'page' => 1], actual: $geo->windowOf(params: ['_limit' => '0']));
	}//end testTheSearchOfASpatialListingIsUnpaged()
}//end class
