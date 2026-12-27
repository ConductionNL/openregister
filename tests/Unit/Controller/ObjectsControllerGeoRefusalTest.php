<?php

/**
 * A malformed geo filter on an object listing is answered 422, not an empty 200.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#scenario-req-geo-004-filter-objects-within-a-bounding-box
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\GeoServices;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Search\Service\Geo\GeoSpatialEvaluator;
use OCA\OpenRegister\Search\Service\Geo\SpatialFilter;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests the geo refusal of the object listing, with the real parser.
 */
class ObjectsControllerGeoRefusalTest extends TestCase {

	/**
	 * The controller with the real spatial filter, built without its other services.
	 *
	 * @param bool $withFilter Whether the spatial filter is wired.
	 *
	 * @return ObjectsController
	 */
	private function controller(bool $withFilter = true): ObjectsController {
		$controller = (new ReflectionClass(ObjectsController::class))->newInstanceWithoutConstructor();
		$filter = null;
		if ($withFilter === true) {
			$filter = new SpatialFilter(parser: new GeoFilterParser(), applier: new GeoFilterApplier(new GeoSpatialEvaluator()));
		}

		$services = new GeoServices(spatialFilter: $filter, pdokGeocoder: null);
		(new ReflectionClass(ObjectsController::class))->getProperty('geo')->setValue($controller, $services);
		return $controller;
	}

	/**
	 * The refusal for a set of query params, or null.
	 *
	 * @param ObjectsController    $controller The controller.
	 * @param array<string, mixed> $params     The query params.
	 *
	 * @return JSONResponse|null
	 */
	private function refusal(ObjectsController $controller, array $params): ?JSONResponse {
		return (new ReflectionClass(ObjectsController::class))->getMethod('geoFilterRefusal')->invoke($controller, $params);
	}

	/**
	 * Malformed bounding boxes, flat and in NC's nested shape.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformed(): array {
		return [
			'west east of east' => [['geo.bbox' => '5.15,52.05,5.10,52.10']],
			'three numbers' => [['geo.bbox' => '5.10,52.05,5.15']],
			'not numbers' => [['geo.bbox' => 'a,b,c,d']],
			'nested' => [['geo' => ['bbox' => '5.15,52.05,5.10,52.10']]],
		];
	}

	/**
	 * A malformed bounding box is answered 422 with the parser's reason.
	 *
	 * @param array<string, mixed> $params The query params.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedBoundingBoxIsA422(array $params): void {
		$response = $this->refusal(controller: $this->controller(), params: $params);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(422, $response->getStatus());
		$this->assertStringStartsWith('geo filter parse error: ', (string)$response->getData()['error']);
		$this->assertArrayNotHasKey('results', $response->getData());
	}//end testAMalformedBoundingBoxIsA422()

	/**
	 * A valid bounding box, no geo filter, or no spatial filter wired: nothing is refused.
	 *
	 * @return void
	 */
	public function testAValidOrAbsentFilterIsNotRefused(): void {
		$this->assertNull($this->refusal(controller: $this->controller(), params: ['geo.bbox' => '5.10,52.05,5.15,52.10']));
		$this->assertNull($this->refusal(controller: $this->controller(), params: ['_limit' => 10]));
		$this->assertNull($this->refusal(controller: $this->controller(withFilter: false), params: ['geo.bbox' => 'a,b,c,d']));
	}//end testAValidOrAbsentFilterIsNotRefused()

	/**
	 * A listing page with a malformed bounding box is refused before either listing path reads anything.
	 *
	 * @return void
	 */
	public function testAListingPageRefusesBeforeReading(): void {
		$objectService = $this->createMock(ObjectOperationsInterface::class);
		$objectService->expects($this->never())->method($this->anything());
		$listing = ['params' => ['geo.bbox' => '5.15,52.05,5.10,52.10'], 'resolved' => []];

		$response = (new ReflectionClass(ObjectsController::class))->getMethod('listingPage')->invoke($this->controller(), $listing, $objectService);

		$this->assertSame(422, $response->getStatus());
		$this->assertStringStartsWith('geo filter parse error: ', (string)$response->getData()['error']);
	}//end testAListingPageRefusesBeforeReading()
}//end class
