<?php

/**
 * Tests that a spatial filter and a property filter combine on the object listing.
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
use OCA\OpenRegister\Controller\Support\GeoServices;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use OCA\OpenRegister\Search\Service\Geo\SpatialFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The listing query carries the property filter and not the spatial one; the rows are narrowed by both.
 */
#[CoversClass(ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoListingParams::class)]
#[UsesClass(GeoServices::class)]
#[UsesClass(SpatialFilter::class)]
#[UsesClass(GeoFilterParser::class)]
#[UsesClass(GeoFilterApplier::class)]
#[UsesClass(GeoSpatialEvaluator::class)]
class ObjectsControllerGeoListingFilterTest extends TestCase {

	/**
	 * The rows in the table: open and near, closed and near, open and far.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ROWS = [
		['id' => 'open-near', 'status' => 'open', 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.091]]],
		['id' => 'closed-near', 'status' => 'closed', 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.091]]],
		['id' => 'open-far', 'status' => 'open', 'locatie' => ['type' => 'Point', 'coordinates' => [5.12, 52.150]]],
	];

	/**
	 * The query the listing handed to the search, captured by the stub.
	 *
	 * @var array<string, mixed>
	 */
	private array $requestParams = [];

	/**
	 * The listing of a request: its query built as the controller builds it, the rows a
	 * table answers to that query (every key a property filter, as the magic search reads
	 * it; an unknown property matches nothing), then the spatial post-filter.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The listing.
	 */
	private function listed(array $params): array {
		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$filter = new SpatialFilter(parser: new GeoFilterParser(), applier: new GeoFilterApplier(evaluator: new GeoSpatialEvaluator()));
		$reflection->getProperty('geo')->setValue($controller, new GeoServices(spatialFilter: $filter, pdokGeocoder: null));
		$reflection->getProperty('withheldListParams')->setValue($controller, []);

		$objectService = $this->createMock(type: ObjectOperationsInterface::class);
		$objectService->method('buildSearchQuery')->willReturnCallback(function (array $requestParams): array {
			$this->requestParams = $requestParams;
			return $requestParams;
		});

		$listing = ['params' => $params, 'resolved' => ['register' => 1, 'schema' => 2, 'schemaEntity' => null]];
		$query = $reflection->getMethod('buildListingQuery')->invoke($controller, $listing, $objectService);
		$rows = array_values(array_filter(self::ROWS, static function (array $row) use ($query): bool {
			foreach ($query as $key => $value) {
				if (($row[$key] ?? null) !== $value) {
					return false;
				}
			}

			return true;
		}));

		return $reflection->getMethod('applyGeoQueryFilters')->invoke($controller, $params, ['results' => $rows, 'total' => count($rows)]);
	}//end listed()

	/**
	 * A near filter and a status filter together keep only the open object inside the radius.
	 *
	 * @return void
	 */
	public function testASpatialAndAPropertyFilterCombine(): void {
		$result = $this->listed(params: ['geo' => ['near' => '5.12,52.09', 'radius' => '1000'], 'status' => 'open']);

		$this->assertSame(expected: ['status' => 'open'], actual: $this->requestParams);
		$this->assertSame(expected: ['open-near'], actual: array_column($result['results'], 'id'));
		$this->assertSame(expected: 1, actual: $result['total']);
	}//end testASpatialAndAPropertyFilterCombine()

	/**
	 * The same request as PHP hands it over, with the dots turned into underscores.
	 *
	 * @return void
	 */
	public function testTheUnderscoredParametersPhpHandsOverCombine(): void {
		$result = $this->listed(params: ['geo_near' => '5.12,52.09', 'geo_radius' => '1000', 'status' => 'open']);

		$this->assertSame(expected: ['status' => 'open'], actual: $this->requestParams);
		$this->assertSame(expected: ['open-near'], actual: array_column($result['results'], 'id'));
	}//end testTheUnderscoredParametersPhpHandsOverCombine()

	/**
	 * A bounding box alone reaches the search as no filter at all.
	 *
	 * @return void
	 */
	public function testABoundingBoxAloneIsNoPropertyFilter(): void {
		$result = $this->listed(params: ['geo.bbox' => '5.10,52.05,5.15,52.10']);

		$this->assertSame(expected: [], actual: $this->requestParams);
		$this->assertSame(expected: ['open-near', 'closed-near'], actual: array_column($result['results'], 'id'));
	}//end testABoundingBoxAloneIsNoPropertyFilter()
}//end class
