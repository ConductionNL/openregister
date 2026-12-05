<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Search\Controller\ODataController;
use OCA\OpenRegister\Search\Service\OData\ODataRefusal;
use OCA\OpenRegister\Search\Service\OData\ODataService;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The OData v4 endpoints: every answer carries OData-Version 4.0, the service root ends in one slash,
 * the entity set passes the query on, and a refusal answers with its own status and body.
 */
class ODataControllerTest extends TestCase {
	/**
	 * The OData service.
	 *
	 * @var ODataService&MockObject
	 */
	private ODataService $odata;

	/**
	 * Set up the double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->odata = $this->createMock(originalClassName: ODataService::class);
	}//end setUp()

	/**
	 * A controller whose service route is the given URL.
	 *
	 * @param string $route  The absolute service route.
	 * @param array  $params The request parameters.
	 *
	 * @return ODataController
	 */
	private function controller(string $route, array $params=[]): ODataController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->with('openregister.oData.service')->willReturn($route);

		return new ODataController(request: $request, odata: $this->odata, urls: $urls);
	}//end controller()

	/**
	 * A header the response was given, read without the server container getHeaders() asks for.
	 *
	 * @param Response $response The response.
	 * @param string   $name     The header name.
	 *
	 * @return string|null
	 */
	private function headerOf(Response $response, string $name): ?string {
		$headers = (new ReflectionProperty(class: Response::class, property: 'headers'))->getValue(object: $response);

		return ($headers[$name] ?? null);
	}//end headerOf()

	/**
	 * The service document is built for the root with exactly one trailing slash, as OData json.
	 *
	 * @return void
	 */
	public function testTheServiceDocumentGetsTheRootWithOneSlash(): void {
		$this->odata->expects($this->once())->method('serviceDocument')->with('https://nc.example/odata/')->willReturn(['value' => []]);

		$response = $this->controller(route: 'https://nc.example/odata//')->service();

		$this->assertSame(expected: ['value' => []], actual: $response->getData());
		$this->assertSame(expected: '4.0', actual: $this->headerOf(response: $response, name: 'OData-Version'));
		$this->assertSame(expected: 'application/json;odata.metadata=minimal', actual: $this->headerOf(response: $response, name: 'Content-Type'));
	}//end testTheServiceDocumentGetsTheRootWithOneSlash()

	/**
	 * A root without a slash gets one.
	 *
	 * @return void
	 */
	public function testARootWithoutASlashGetsOne(): void {
		$this->odata->expects($this->once())->method('serviceDocument')->with('https://nc.example/odata/')->willReturn([]);

		$this->controller(route: 'https://nc.example/odata')->service();
	}//end testARootWithoutASlashGetsOne()

	/**
	 * The metadata document is XML with the OData version.
	 *
	 * @return void
	 */
	public function testMetadataIsXml(): void {
		$this->odata->method('metadata')->willReturn('<edmx:Edmx Version="4.0"/>');

		$response = $this->controller(route: 'https://nc.example/odata/')->metadata();

		$this->assertSame(expected: '<edmx:Edmx Version="4.0"/>', actual: $response->render());
		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: 'application/xml', actual: $this->headerOf(response: $response, name: 'Content-Type'));
		$this->assertSame(expected: '4.0', actual: $this->headerOf(response: $response, name: 'OData-Version'));
	}//end testMetadataIsXml()

	/**
	 * An entity set passes register, schema, the query and the root on, and answers the page.
	 *
	 * @return void
	 */
	public function testAnEntitySetPassesTheQueryOn(): void {
		$params = ['$top' => '2', '$filter' => "status eq 'open'"];
		$this->odata->expects($this->once())->method('entitySet')
			->with('woo', 'besluit', $params, 'https://nc.example/odata/')
			->willReturn(['@odata.context' => 'x', 'value' => [['id' => 'u-1']]]);

		$response = $this->controller(route: 'https://nc.example/odata/', params: $params)->entitySet(register: 'woo', schema: 'besluit');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: [['id' => 'u-1']], actual: $response->getData()['value']);
		$this->assertSame(expected: '4.0', actual: $this->headerOf(response: $response, name: 'OData-Version'));
	}//end testAnEntitySetPassesTheQueryOn()

	/**
	 * A refusal answers with its own status and OData error body, still as OData json.
	 *
	 * @return void
	 */
	public function testARefusalAnswersWithItsStatusAndBody(): void {
		$body = ['error' => ['code' => 'Forbidden', 'message' => 'No read right on this schema.']];
		$this->odata->method('entitySet')->willThrowException(new ODataRefusal(message: 'forbidden', status: 403, body: $body));

		$response = $this->controller(route: 'https://nc.example/odata/')->entitySet(register: 'woo', schema: 'geheim');

		$this->assertSame(expected: 403, actual: $response->getStatus());
		$this->assertSame(expected: $body, actual: $response->getData());
		$this->assertSame(expected: '4.0', actual: $this->headerOf(response: $response, name: 'OData-Version'));
	}//end testARefusalAnswersWithItsStatusAndBody()
}//end class
