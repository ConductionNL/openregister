<?php

/**
 * KvkProvider answers from the seeded mock register when no real source is usable.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- test method names + arrange/act/assert structure make intent obvious; matches KvkProviderTest.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearch;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\Providers\KvkMockRegister;
use OCA\OpenRegister\Service\Integration\Providers\KvkProvider;
use OCA\OpenRegister\Service\Integration\Providers\MockRegisterPage;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */
class KvkProviderMockRegisterTest extends TestCase {

	/**
	 * Mocked router.
	 *
	 * @var ExternalIntegrationRouter&MockObject
	 */
	private $router;

	/**
	 * Mocked mock register.
	 *
	 * @var KvkMockRegister&MockObject
	 */
	private $register;

	/**
	 * System under test.
	 *
	 * @var KvkProvider
	 */
	private KvkProvider $provider;

	protected function setUp(): void {
		parent::setUp();
		$this->router   = $this->createMock(ExternalIntegrationRouter::class);
		$this->register = $this->createMock(KvkMockRegister::class);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->provider = new KvkProvider(
			routing: new ConnectorRouting(router: $this->router, appManager: $this->createMock(IAppManager::class), l10n: $l10n),
			logger: $this->createMock(LoggerInterface::class),
			mockRegister: $this->register
		);
	}//end setUp()

	private function noConnector(): void {
		$this->router->method('sourceConfiguration')->willThrowException(
			new ProviderUnavailableException(message: 'no connector', cause: ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN)
		);
	}//end noConnector()

	public function testWithoutAConnectorTheMockRegisterAnswersByNumber(): void {
		$this->noConnector();
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->once())->method('byNumber')->with('90733105')
			->willReturn([['kvkNummer' => '90733105', 'naam' => 'Groenwerk Van Dijk B.V.']]);
		$this->router->expects($this->never())->method('call');

		$result = $this->provider->lookupByKvkNumber('90733105');

		$this->assertSame(1, $result['total']);
		$this->assertSame('Groenwerk Van Dijk B.V.', $result['results'][0]['naam']);
		$this->assertArrayNotHasKey('unavailable', $result);
	}//end testWithoutAConnectorTheMockRegisterAnswersByNumber()

	public function testWithoutAConnectorTheMockRegisterAnswersASearch(): void {
		$this->noConnector();
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->once())->method('search')->with('Groenwerk', new MockRegisterPage(10, 2))
			->willReturn([['kvkNummer' => '90733105', 'naam' => 'Groenwerk Van Dijk B.V.']]);

		$result = $this->provider->searchCompanies(new CompanySearch(query: 'Groenwerk', limit: 10, page: 2));

		$this->assertSame(1, $result['total']);
		$this->assertSame(10, $result['limit']);
		$this->assertSame(2, $result['page']);
	}//end testWithoutAConnectorTheMockRegisterAnswersASearch()

	public function testAMockFlaggedSourceIsAnsweredFromTheRegister(): void {
		$this->router->method('sourceConfiguration')->willReturn(['mock' => true, 'mockResponse' => ['resultaten' => []]]);
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->method('byNumber')->willReturn([['kvkNummer' => '90733105', 'naam' => 'Groenwerk']]);
		$this->router->expects($this->never())->method('call');

		$this->assertSame(1, $this->provider->lookupByKvkNumber('90733105')['total']);
	}//end testAMockFlaggedSourceIsAnsweredFromTheRegister()

	public function testARealSourceIsNeverBypassed(): void {
		$this->router->method('sourceConfiguration')->willReturn(['location' => 'https://api.kvk.nl']);
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->never())->method('byNumber');
		$this->router->expects($this->once())->method('call')->willReturn(['resultaten' => [['kvkNummer' => '1']]]);

		$this->assertSame(1, $this->provider->lookupByKvkNumber('12345678')['total']);
	}//end testARealSourceIsNeverBypassed()

	public function testWithoutTheMockRegisterTheLookupDegradesAsBefore(): void {
		$this->noConnector();
		$this->register->method('isInstalled')->willReturn(false);
		$this->register->expects($this->never())->method('byNumber');
		$this->router->method('call')->willThrowException(
			new ProviderUnavailableException(message: 'no connector', cause: ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN)
		);

		$result = $this->provider->lookupByKvkNumber('90733105');

		$this->assertTrue($result['unavailable']);
		$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, $result['cause']);
	}//end testWithoutTheMockRegisterTheLookupDegradesAsBefore()

	public function testAnUpstreamOutageIsNotAnsweredFromTheMock(): void {
		$this->router->method('sourceConfiguration')->willThrowException(
			new ProviderUnavailableException(message: 'down', cause: ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN)
		);
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->never())->method('byNumber');
		$this->router->method('call')->willReturn(['resultaten' => []]);

		$this->assertSame(0, $this->provider->lookupByKvkNumber('90733105')['total']);
	}//end testAnUpstreamOutageIsNotAnsweredFromTheMock()

	public function testTheLeafListIsAnsweredFromTheMockRegister(): void {
		$this->noConnector();
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->once())->method('search')->with('Groenwerk', new MockRegisterPage(5, 3))
			->willReturn([['kvkNummer' => '90733105']]);
		$this->router->expects($this->never())->method('call');

		$rows = $this->provider->list(
			new ObjectRef(register: 'r', schema: 's', id: 'o'),
			['_search' => 'Groenwerk', '_limit' => '5', '_page' => '3']
		);

		$this->assertSame([['kvkNummer' => '90733105']], $rows);
	}//end testTheLeafListIsAnsweredFromTheMockRegister()

	public function testTheLeafListWithoutFiltersAsksTheMockForTheFirstPage(): void {
		$this->noConnector();
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->once())->method('search')->with('', new MockRegisterPage(25, 1))->willReturn([]);

		$ref = new ObjectRef(register: 'r', schema: 's', id: 'o');
		$this->assertSame([], $this->provider->list($ref));
	}//end testTheLeafListWithoutFiltersAsksTheMockForTheFirstPage()

	public function testAnUnreadableSourceConfigurationIsNotTheMock(): void {
		$this->router->method('sourceConfiguration')->willThrowException(new RuntimeException('config table gone'));
		$this->register->method('isInstalled')->willReturn(true);
		$this->register->expects($this->never())->method('byNumber');
		$this->router->expects($this->once())->method('call')->willReturn(['resultaten' => [['kvkNummer' => '1']]]);

		$this->assertSame(1, $this->provider->lookupByKvkNumber('12345678')['total']);
	}//end testAnUnreadableSourceConfigurationIsNotTheMock()
}//end class
