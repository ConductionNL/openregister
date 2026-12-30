<?php

/**
 * RBAC-scoped geo read tests for the Search GeoController.
 *
 * Closes geo-metadata-kaart REQ-GEO-008. The geo endpoints (geoSearch, geoJson,
 * wfs) MUST NOT widen data access: their outputs are built strictly from the
 * rows the object listing (ObjectListingInterface, answered by the object API's
 * index()) returns, and that listing already enforces per-object RBAC.
 *
 * Moved from ObjectsControllerGeoTest with the endpoints (search.md S4c).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectListingInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Controller\GeoController;
use OCA\OpenRegister\Search\Service\Geo\GeoFeatureCollectionBuilder;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Search\Service\Geo\RdCrsTransformer;
use OCA\OpenRegister\Search\Service\Geo\SpatialFilter;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Controller\GeoController::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\FeatureShape::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\GeoFeatureCollectionBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\GeoResponseCrs::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsFactory::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\GetFeatureRequest::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\RdCrsTransformer::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Geo\SpatialFilter::class)]
class GeoControllerTest extends TestCase {

	/**
	 * HTTP request mock for the controller under test.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The object listing the controller reads its rows from.
	 *
	 * @var ObjectListingInterface&MockObject
	 */
	private ObjectListingInterface $listing;

	/**
	 * A controller whose listing answers a known RBAC-scoped result.
	 *
	 * @param array                 $scopedResults The rows the listing would return (already RBAC-scoped).
	 * @param GeoFilterParser|null  $parser        Geo filter parser (null with the applier → not configured).
	 * @param GeoFilterApplier|null $applier       Geo filter applier (null with the parser → not configured).
	 * @param bool                  $withBuilder   Whether the GeoJSON feature builder is wired.
	 *
	 * @return GeoController
	 */
	private function controller(
		array $scopedResults,
		?GeoFilterParser $parser=null,
		?GeoFilterApplier $applier=null,
		bool $withBuilder=true,
	): GeoController {
		$this->request = $this->createMock(IRequest::class);
		$this->listing = $this->createMock(ObjectListingInterface::class);
		$this->listing->method('renderScopedListing')->willReturn(
			new JSONResponse(['results' => $scopedResults, 'total' => count($scopedResults)])
		);

		$spatialFilter = null;
		if ($parser !== null && $applier !== null) {
			$spatialFilter = new SpatialFilter(parser: $parser, applier: $applier);
		}

		$builder = null;
		if ($withBuilder === true) {
			$builder = new GeoFeatureCollectionBuilder();
		}

		return new GeoController($this->request, $this->listing, $spatialFilter, $builder);
	}//end controller()

	private function scopedRows(): array {
		// Pretend the listing (RBAC) only returned objects 1 and 2 — object 3
		// is filtered out for this caller and MUST never appear in geo output.
		return [
			['id' => 1, 'title' => 'Visible A', 'locatie' => ['type' => 'Point', 'coordinates' => [5.1, 52.0]]],
			['id' => 2, 'title' => 'Visible B', 'locatie' => ['type' => 'Point', 'coordinates' => [4.9, 52.3]]],
		];
	}//end scopedRows()

	private function service(): ObjectOperationsInterface {
		return $this->createMock(ObjectOperationsInterface::class);
	}//end service()

	public function testGeoJsonOnlyExposesRbacScopedRows(): void {
		$controller = $this->controller($this->scopedRows());
		$this->request->method('getParams')->willReturn([]);

		$response = $controller->geoJson('reg', 'sch', $this->service());
		$this->assertInstanceOf(JSONResponse::class, $response);

		$data = $response->getData();
		$this->assertSame('FeatureCollection', $data['type']);
		$this->assertCount(2, $data['features']);

		$ids = array_map(static fn ($f) => $f['id'], $data['features']);
		$this->assertSame([1, 2], $ids);
		$this->assertNotContains(3, $ids, 'RBAC-filtered object must never appear in GeoJSON output');
	}//end testGeoJsonOnlyExposesRbacScopedRows()

	public function testWfsOnlyExposesRbacScopedRows(): void {
		$controller = $this->controller($this->scopedRows());
		$this->request->method('getParams')->willReturn([]);

		$response = $controller->wfs('reg', 'sch', $this->service());
		$data = $response->getData();
		$this->assertSame(2, $data['numberReturned']);
	}//end testWfsOnlyExposesRbacScopedRows()

	public function testGeoJsonAndWfsReadTheListingOfTheirRegisterAndSchemaWithNothingWithheld(): void {
		$controller = $this->controller($this->scopedRows());
		$this->request->method('getParams')->willReturn([]);
		$service = $this->service();
		$this->listing->expects($this->exactly(2))->method('renderScopedListing')->with('reg', 'sch', $service);

		$controller->geoJson('reg', 'sch', $service);
		$controller->wfs('reg', 'sch', $service);
	}//end testGeoJsonAndWfsReadTheListingOfTheirRegisterAndSchemaWithNothingWithheld()

	public function testEmptyRbacScopeYieldsEmptyGeoJson(): void {
		// A caller with no read access -> the listing returns no rows ->
		// geo output is empty (no IDOR leakage).
		$controller = $this->controller([]);
		$this->request->method('getParams')->willReturn([]);

		$response = $controller->geoJson('reg', 'sch', $this->service());
		$data = $response->getData();
		$this->assertSame([], $data['features']);
	}//end testEmptyRbacScopeYieldsEmptyGeoJson()

	public function testAListingThatIsNotJsonYieldsNoFeatures(): void {
		$controller = $this->controller([]);
		$this->listing = $this->createMock(ObjectListingInterface::class);
		$this->listing->method('renderScopedListing')->willReturn(new \OCP\AppFramework\Http\Response());
		$controller = new GeoController($this->request, $this->listing, null, new GeoFeatureCollectionBuilder());
		$this->request->method('getParams')->willReturn([]);

		$this->assertSame([], $controller->geoJson('reg', 'sch', $this->service())->getData()['features']);
	}//end testAListingThatIsNotJsonYieldsNoFeatures()

	public function testGeoJsonBodyIsValidGeoJson(): void {
		$controller = $this->controller($this->scopedRows());
		$this->request->method('getParams')->willReturn([]);

		$response = $controller->geoJson('reg', 'sch', $this->service());
		$data = $response->getData();
		$this->assertArrayHasKey('type', $data);
		$this->assertArrayHasKey('features', $data);
		$this->assertSame('Feature', $data['features'][0]['type']);
	}//end testGeoJsonBodyIsValidGeoJson()

	/**
	 * Rows with a point at Amsterdam Centraal, and a controller over them.
	 *
	 * @param string $accept The `Accept-Crs` header.
	 *
	 * @return GeoController The controller.
	 */
	private function controllerAskedFor(string $accept): GeoController {
		$controller = $this->controller(
			[['id' => 'a', 'location' => ['type' => 'Point', 'coordinates' => [4.9003, 52.3791]]]]
		);
		$this->request->method('getParams')->willReturn([]);
		$this->request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === 'Accept-Crs') ? $accept : ''
		);

		return $controller;
	}//end controllerAskedFor()

	public function testGeoJsonAnswersInRdWhenAskedAndNamesIt(): void {
		$response = $this->controllerAskedFor('EPSG:28992')->geoJson('1', '2', $this->service());

		$this->assertSame(
			(new RdCrsTransformer())->wgs84ToRd(longitude: 4.9003, latitude: 52.3791),
			$response->getData()['features'][0]['geometry']['coordinates']
		);
		$this->assertSame('EPSG:28992', $response->getHeaders()['Content-Crs']);
	}//end testGeoJsonAnswersInRdWhenAskedAndNamesIt()

	public function testWfsAnswersInRdWhenAsked(): void {
		$response = $this->controllerAskedFor('epsg:28992')->wfs('1', '2', $this->service());

		$this->assertGreaterThan(1000, $response->getData()['features'][0]['geometry']['coordinates'][0]);
		$this->assertSame('EPSG:28992', $response->getHeaders()['Content-Crs']);
	}//end testWfsAnswersInRdWhenAsked()

	public function testWithoutAnAcceptCrsTheBodyAndHeadersStayAsTheyWere(): void {
		$response = $this->controllerAskedFor('')->geoJson('1', '2', $this->service());

		$this->assertSame([4.9003, 52.3791], $response->getData()['features'][0]['geometry']['coordinates']);
		$this->assertArrayNotHasKey('Content-Crs', $response->getHeaders());
	}//end testWithoutAnAcceptCrsTheBodyAndHeadersStayAsTheyWere()

	public function testAskingForWgs84KeepsTheCoordinatesAndNamesTheCrs(): void {
		$response = $this->controllerAskedFor('EPSG:4326')->geoJson('1', '2', $this->service());

		$this->assertSame([4.9003, 52.3791], $response->getData()['features'][0]['geometry']['coordinates']);
		$this->assertSame('EPSG:4326', $response->getHeaders()['Content-Crs']);
	}//end testAskingForWgs84KeepsTheCoordinatesAndNamesTheCrs()

	public function testAnUnsupportedCrsIsRefusedWith406BeforeAnyRowIsRead(): void {
		foreach (['geoJson', 'wfs'] as $endpoint) {
			$controller = $this->controllerAskedFor('EPSG:3857');
			$this->listing->expects($this->never())->method('renderScopedListing');

			$response = $controller->$endpoint('1', '2', $this->service());

			$this->assertSame(406, $response->getStatus());
			$this->assertSame(['EPSG:4326', 'EPSG:28992'], $response->getData()['supported']);
			$this->assertStringContainsString('EPSG:28992', $response->getData()['error']);
		}
	}//end testAnUnsupportedCrsIsRefusedWith406BeforeAnyRowIsRead()

	public function testGeoJsonNotConfiguredReturns501(): void {
		$controller = $this->controller($this->scopedRows(), withBuilder: false);

		$this->assertSame(501, $controller->geoJson('reg', 'sch', $this->service())->getStatus());
		$this->assertSame(501, $controller->wfs('reg', 'sch', $this->service())->getStatus());
	}//end testGeoJsonNotConfiguredReturns501()

	public function testGeoSearchPostFiltersOnlyTheRbacScopedRows(): void {
		$parser = $this->createMock(GeoFilterParser::class);
		$parser->method('fromGeoSearchBody')->willReturn([['op' => 'within', 'geometry' => []]]);

		$applier = $this->createMock(GeoFilterApplier::class);
		// The applier is handed the rows the listing returned — never a wider set.
		$applier->expects($this->once())
			->method('applyAll')
			->with($this->scopedRows(), [['op' => 'within', 'geometry' => []]])
			->willReturn([$this->scopedRows()[0]]);

		$controller = $this->controller($this->scopedRows(), $parser, $applier);
		$this->request->method('getParams')->willReturn(['geometry' => ['within' => []]]);

		$response = $controller->geoSearch('reg', 'sch', $this->service());

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertCount(1, $data['results']);
		// The total is recomputed from the filtered set, not left at the listing's.
		$this->assertSame(1, $data['total']);
	}//end testGeoSearchPostFiltersOnlyTheRbacScopedRows()

	/**
	 * The geo-search body's own keys are withheld from its listing.
	 *
	 * A filter on a property the schema does not declare matches nothing, so a
	 * `geometry` key read as a filter emptied every geo-search.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	public function testTheGeoSearchBodyIsWithheldFromItsListing(): void {
		$parser = $this->createMock(GeoFilterParser::class);
		$parser->method('fromGeoSearchBody')->willReturn([['op' => 'within', 'geometry' => []]]);
		$applier = $this->createMock(GeoFilterApplier::class);
		$applier->method('applyAll')->willReturnArgument(0);

		$controller = $this->controller($this->scopedRows(), $parser, $applier);
		$service = $this->service();
		$this->listing->expects($this->once())->method('renderScopedListing')
			->with('reg', 'sch', $service, ['geometry', 'property']);
		$this->request->method('getParams')->willReturn(['geometry' => ['within' => []], 'property' => 'locatie']);

		$controller->geoSearch('reg', 'sch', $service);
	}//end testTheGeoSearchBodyIsWithheldFromItsListing()

	public function testGeoSearchReturns422ForAnUnparseableGeometry(): void {
		$parser = $this->createMock(GeoFilterParser::class);
		$parser->method('fromGeoSearchBody')
			->willThrowException(new \InvalidArgumentException('geometry.within must be a Polygon'));

		$applier = $this->createMock(GeoFilterApplier::class);
		$applier->expects($this->never())->method('applyAll');

		$controller = $this->controller([], $parser, $applier);
		$this->request->method('getParams')->willReturn(['geometry' => ['within' => 'nonsense']]);

		$response = $controller->geoSearch('reg', 'sch', $this->service());

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('geometry.within must be a Polygon', $response->getData()['error']);
	}//end testGeoSearchReturns422ForAnUnparseableGeometry()

	public function testGeoSearchReturns501WhenTheFilterPrimitivesAreNotConfigured(): void {
		$controller = $this->controller([]);

		$response = $controller->geoSearch('reg', 'sch', $this->service());

		$this->assertSame(501, $response->getStatus());
		$this->assertSame('Geo filtering primitives not configured', $response->getData()['error']);
	}//end testGeoSearchReturns501WhenTheFilterPrimitivesAreNotConfigured()

	public function testAGeoSearchListingThatIsNotJsonIsAnsweredAsItIs(): void {
		$parser = $this->createMock(GeoFilterParser::class);
		$parser->method('fromGeoSearchBody')->willReturn([]);
		$applier = $this->createMock(GeoFilterApplier::class);
		$applier->expects($this->never())->method('applyAll');
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturn([]);
		$listing = $this->createMock(ObjectListingInterface::class);
		$answer = new \OCP\AppFramework\Http\Response();
		$listing->method('renderScopedListing')->willReturn($answer);

		$controller = new GeoController($this->request, $listing, new SpatialFilter(parser: $parser, applier: $applier), null);

		$this->assertSame($answer, $controller->geoSearch('reg', 'sch', $this->service()));
	}//end testAGeoSearchListingThatIsNotJsonIsAnsweredAsItIs()
}//end class
