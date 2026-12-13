<?php

/**
 * Geo tests for what stays on ObjectsController: geocoding and the listing the geo endpoints read.
 *
 * Closes geo-metadata-kaart REQ-GEO-005. The geo-search, GeoJSON and WFS
 * endpoints moved to the Search GeoController (GeoControllerTest); they read
 * their rows through renderScopedListing(), which is index() with the geo-search
 * body withheld.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterApplier;
use OCA\OpenRegister\Search\Service\Geo\GeoFilterParser;
use OCA\OpenRegister\Service\Geo\GeocodeOptions;
use OCA\OpenRegister\Service\Geo\PdokGeocoder;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class ObjectsControllerGeoTest extends TestCase {

	/**
	 * HTTP request mock for the controller under test.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * Build an ObjectsController with the geo-filter primitives wired and
	 * index() stubbed to a known RBAC-scoped result.
	 *
	 * @param array $scopedResults The rows index() would return.
	 * @param GeoFilterParser|null $parser Geo filter parser (null → not configured).
	 * @param GeoFilterApplier|null $applier Geo filter applier (null → not configured).
	 *
	 * @return ObjectsController
	 */
	private function controllerWithGeoSearch(
		array $scopedResults,
		?GeoFilterParser $parser,
		?GeoFilterApplier $applier,
	): ObjectsController {
		$this->request = $this->createMock(IRequest::class);

		$controller = $this->getMockBuilder(ObjectsController::class)
			->setConstructorArgs(ObjectsControllerFactory::args(
				'openregister',
				$this->request,
				$this->createMock(IAppConfig::class),
				$this->createMock(IAppManager::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(RegisterMapper::class),
				$this->createMock(SchemaMapper::class),
				$this->createMock(AuditTrailMapper::class),
				$this->createMock(ObjectService::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(ExportService::class),
				$this->createMock(ImportService::class),
				$this->createMock(IEventDispatcher::class),
				$this->createMock(LoggerInterface::class),
				$parser,
				$applier
			))
			->onlyMethods(['index'])
			->getMock();

		$controller->method('index')->willReturn(
			new JSONResponse(['results' => $scopedResults, 'total' => count($scopedResults)])
		);

		return $controller;
	}//end controllerWithGeoSearch()

	/**
	 * Build an ObjectsController with only the PDOK geocoder wired.
	 *
	 * @param PdokGeocoder|null $geocoder The geocoder (null → not configured).
	 *
	 * @return ObjectsController
	 */
	private function controllerWithGeocoder(?PdokGeocoder $geocoder): ObjectsController {
		$this->request = $this->createMock(IRequest::class);

		return ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class),
			null,
			null,
			null,
			null,
			null,
			$geocoder
		);
	}//end controllerWithGeocoder()

	/**
	 * The listing the geo endpoints read withholds the named parameters, and only while it runs.
	 *
	 * A filter on a property the schema does not declare matches nothing, so a
	 * `geometry` key read as a filter emptied every geo-search.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	public function testTheScopedListingWithholdsTheNamedParametersOnlyWhileItRuns(): void {
		$controller = $this->controllerWithGeoSearch([], null, null);
		$withheld = new \ReflectionProperty(ObjectsController::class, 'withheldListParams');
		$during = null;
		$service = $this->createMock(ObjectService::class);
		$controller->expects($this->once())->method('index')->with('reg', 'sch', $service)->willReturnCallback(
			function () use (&$during, $withheld, $controller): JSONResponse {
				$during = $withheld->getValue($controller);
				return new JSONResponse(['results' => [], 'total' => 0]);
			}
		);

		$answer = $controller->renderScopedListing('reg', 'sch', $service, ['geometry', 'property']);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(['results' => [], 'total' => 0], $answer->getData());
		$this->assertSame(['geometry', 'property'], $during, 'the listing read the body as filters');
		$this->assertSame([], $withheld->getValue($controller), 'a later listing on the same controller would lose its filters');
	}//end testTheScopedListingWithholdsTheNamedParametersOnlyWhileItRuns()

	/**
	 * A withheld parameter reaches no listing query; every other parameter still does.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	public function testAWithheldParameterReachesNoListingQuery(): void {
		$controller = $this->controllerWithGeoSearch([], null, null);
		$this->request->method('getParams')->willReturn(['geometry' => ['within' => []], 'property' => 'locatie', 'naam' => 'Jordaan', '_limit' => 5]);
		$build = new \ReflectionMethod(ObjectsController::class, 'buildListingQuery');
		$withheld = new \ReflectionProperty(ObjectsController::class, 'withheldListParams');
		$listing = ['register' => 'reg', 'schema' => 'sch', 'resolved' => ['register' => 1, 'schema' => 2]];

		$withheld->setValue($controller, ['geometry', 'property']);
		$service = $this->createMock(ObjectService::class);
		$service->expects($this->once())->method('buildSearchQuery')
			->with(['naam' => 'Jordaan', '_limit' => 5], 1, 2)
			->willReturn([]);
		$build->invoke($controller, $listing, $service);

		$withheld->setValue($controller, []);
		$plain = $this->createMock(ObjectService::class);
		$plain->expects($this->once())->method('buildSearchQuery')
			->with(['geometry' => ['within' => []], 'property' => 'locatie', 'naam' => 'Jordaan', '_limit' => 5], 1, 2)
			->willReturn([]);
		$build->invoke($controller, $listing, $plain);
	}//end testAWithheldParameterReachesNoListingQuery()

	public function testGeocodeForwardsAFreeTextQueryToPdok(): void {
		$geocoder = $this->createMock(PdokGeocoder::class);
		$geocoder->method('isAvailable')->willReturn(true);
		$geocoder->expects($this->once())
			->method('geocodeFree')
			->with('Nieuwe Gracht 1 Utrecht', $this->equalTo(new GeocodeOptions(5, true)))
			->willReturn([['weergavenaam' => 'Nieuwe Gracht 1, Utrecht']]);

		$controller = $this->controllerWithGeocoder($geocoder);
		$this->request->method('getParams')->willReturn(
			['q' => 'Nieuwe Gracht 1 Utrecht', 'bagOnly' => 'true']
		);

		$response = $controller->geocode();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['available']);
		$this->assertCount(1, $response->getData()['suggestions']);
	}//end testGeocodeForwardsAFreeTextQueryToPdok()

	public function testGeocodeReverseGeocodesALonLatPair(): void {
		$geocoder = $this->createMock(PdokGeocoder::class);
		$geocoder->method('isAvailable')->willReturn(true);
		$geocoder->expects($this->once())
			->method('reverseGeocode')
			->with(5.12, 52.09)
			->willReturn(['weergavenaam' => 'Domplein, Utrecht']);
		$geocoder->expects($this->never())->method('geocodeFree');

		$controller = $this->controllerWithGeocoder($geocoder);
		$this->request->method('getParams')->willReturn(['lon' => '5.12', 'lat' => '52.09']);

		$response = $controller->geocode();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Domplein, Utrecht', $response->getData()['address']['weergavenaam']);
	}//end testGeocodeReverseGeocodesALonLatPair()

	public function testGeocodeReturns422WithoutAQueryOrACoordinatePair(): void {
		$geocoder = $this->createMock(PdokGeocoder::class);
		$geocoder->method('isAvailable')->willReturn(true);

		$controller = $this->controllerWithGeocoder($geocoder);
		$this->request->method('getParams')->willReturn([]);

		$response = $controller->geocode();

		$this->assertSame(422, $response->getStatus());
		$this->assertStringContainsString('requires either', $response->getData()['error']);
	}//end testGeocodeReturns422WithoutAQueryOrACoordinatePair()

	public function testGeocodeDegradesToAnEmptySuggestionListWhenPdokIsNotWired(): void {
		$controller = $this->controllerWithGeocoder(null);

		$response = $controller->geocode();

		// Geocoding is non-blocking (REQ-GEO-005): never an error status.
		$this->assertSame(200, $response->getStatus());
		$this->assertFalse($response->getData()['available']);
		$this->assertSame([], $response->getData()['suggestions']);
	}//end testGeocodeDegradesToAnEmptySuggestionListWhenPdokIsNotWired()
}//end class
