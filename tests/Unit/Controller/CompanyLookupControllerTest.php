<?php

/**
 * Contract tests for {@see \OCA\OpenRegister\Controller\CompanyLookupController}.
 *
 * Covers the two free-text company-search endpoints: the 200 success relay of
 * the provider envelope, and the AD-23 degraded relay (`503` carrying
 * `details.cause`) when the OpenConnector source is missing or the upstream
 * register is down.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-company-lookup/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\CompanyLookupController;
use OCA\OpenRegister\Controller\Support\CompanyLookupControllerServices;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearch;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactory;
use OCA\OpenRegister\Service\Integration\Providers\KvkProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesProvider;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * CompanyLookupControllerTest.
 */
class CompanyLookupControllerTest extends TestCase {

	/**
	 * HTTP request mock.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * KvK lookup leaf mock.
	 *
	 * @var KvkProvider&MockObject
	 */
	private KvkProvider&MockObject $kvk;

	/**
	 * OpenCorporates lookup leaf mock.
	 *
	 * @var OpenCorporatesProvider&MockObject
	 */
	private OpenCorporatesProvider&MockObject $openCorporates;

	/**
	 * Controller under test.
	 *
	 * @var CompanyLookupController
	 */
	private CompanyLookupController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->kvk = $this->createMock(KvkProvider::class);
		$this->openCorporates = $this->createMock(OpenCorporatesProvider::class);

		$this->controller = new CompanyLookupController(
			$this->request,
			new CompanyLookupControllerServices(
				$this->kvk,
				$this->openCorporates,
				new CompanySearchFactory()
			)
		);
	}//end setUp()

	/**
	 * Stub the request params from a simple map.
	 *
	 * @param array<string,mixed> $params The params the request should answer.
	 *
	 * @return void
	 */
	private function withParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($params): mixed {
				return ($params[$key] ?? $default);
			}
		);
	}//end withParams()

	public function testKvkSearchRelaysTheProviderEnvelope(): void {
		$this->withParams(['q' => 'Conduction', 'limit' => 5, 'page' => 2, 'plaats' => 'Utrecht']);

		$this->kvk->expects($this->once())
			->method('searchCompanies')
			->with((new CompanySearch('Conduction', 5, 2))->narrowedBy(['plaats' => 'Utrecht']))
			->willReturn(
				[
					'results' => [['kvkNummer' => '12345678', 'naam' => 'Conduction B.V.']],
					'total' => 1,
					'limit' => 5,
					'page' => 2,
				]
			);

		$response = $this->controller->kvkSearch();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(1, $data['total']);
		$this->assertSame('12345678', $data['results'][0]['kvkNummer']);
	}//end testKvkSearchRelaysTheProviderEnvelope()

	public function testKvkSearchRelaysADegradedProviderAs503WithCause(): void {
		$this->withParams(['q' => 'Conduction']);

		$this->kvk->method('searchCompanies')->willReturn(
			['unavailable' => true, 'cause' => 'openconnector-source-missing']
		);

		$response = $this->controller->kvkSearch();

		$this->assertSame(503, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('openconnector-source-missing', $data['details']['cause']);
		$this->assertStringContainsString('kvk', $data['error']);
	}//end testKvkSearchRelaysADegradedProviderAs503WithCause()

	public function testOpenCorporatesSearchForwardsTheJurisdictionAndRelaysResults(): void {
		$this->withParams(['q' => 'Acme', 'jurisdiction' => 'nl', 'limit' => 10, 'page' => 1]);

		$this->openCorporates->expects($this->once())
			->method('searchCompanies')
			->with((new CompanySearch('Acme', 10, 1))->narrowedBy(['jurisdiction' => 'nl']))
			->willReturn(['results' => [['name' => 'Acme N.V.']], 'total' => 1, 'limit' => 10, 'page' => 1]);

		$response = $this->controller->openCorporatesSearch();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Acme N.V.', $response->getData()['results'][0]['name']);
	}//end testOpenCorporatesSearchForwardsTheJurisdictionAndRelaysResults()

	public function testOpenCorporatesSearchRelaysADegradedProviderAs503WithCause(): void {
		$this->withParams(['q' => 'Acme']);

		$this->openCorporates->method('searchCompanies')->willReturn(
			['unavailable' => true, 'cause' => 'upstream-service-down']
		);

		$response = $this->controller->openCorporatesSearch();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('upstream-service-down', $response->getData()['details']['cause']);
	}//end testOpenCorporatesSearchRelaysADegradedProviderAs503WithCause()

	public function testKvkCompanyWithoutANumberIsRefusedBeforeTheProviderIsAsked(): void {
		$this->withParams(['kvkNumber' => '   ']);
		$this->kvk->expects($this->never())->method('lookupByKvkNumber');

		$response = $this->controller->kvkCompany();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'kvkNumber is required'], $response->getData());
	}//end testKvkCompanyWithoutANumberIsRefusedBeforeTheProviderIsAsked()

	public function testKvkCompanyLooksUpTheTrimmedNumberAndRelaysTheEnvelope(): void {
		$this->withParams(['kvkNumber' => ' 12345678 ']);
		$envelope = ['results' => [['kvkNummer' => '12345678', 'naam' => 'Conduction B.V.']], 'total' => 1];
		$this->kvk->expects($this->once())->method('lookupByKvkNumber')->with('12345678')->willReturn($envelope);

		$response = $this->controller->kvkCompany();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($envelope, $response->getData());
	}//end testKvkCompanyLooksUpTheTrimmedNumberAndRelaysTheEnvelope()

	public function testKvkCompanyRelaysADegradedProviderAs503WithCause(): void {
		$this->withParams(['kvkNumber' => '12345678']);
		$this->kvk->method('lookupByKvkNumber')->willReturn(['unavailable' => true, 'cause' => 'upstream-service-down']);

		$response = $this->controller->kvkCompany();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('kvk source is not available', $response->getData()['error']);
		$this->assertSame('upstream-service-down', $response->getData()['details']['cause']);
	}//end testKvkCompanyRelaysADegradedProviderAs503WithCause()
}//end class
