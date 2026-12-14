<?php

/**
 * BrpPersonProvider: no instance configuration, a mock register that fails, and loosely shaped relatives.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\Providers\BrpMockRegister;
use OCA\OpenRegister\Service\Integration\Providers\BrpPersonProvider;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge shapes of the BRP provider.
 */
class BrpPersonProviderCoverageTest extends TestCase {

	private const RESIDENT = '999990627';

	/** @var ExternalIntegrationRouter&MockObject */
	private ExternalIntegrationRouter&MockObject $router;

	protected function setUp(): void {
		parent::setUp();
		$this->router = $this->createMock(ExternalIntegrationRouter::class);
	}//end setUp()

	private function provider(?IConfig $config, ?BrpMockRegister $mock = null): BrpPersonProvider {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new BrpPersonProvider(
			routing: new ConnectorRouting(router: $this->router, appManager: $this->createMock(IAppManager::class), l10n: $l10n),
			logger: $this->createMock(LoggerInterface::class),
			config: $config,
			mockRegister: $mock,
		);
	}//end provider()

	public function testWithoutInstanceConfigurationTheFamilyLookupDegradesForLackOfASecret(): void {
		$this->router->expects($this->never())->method('callWithMeta');

		$answer = $this->provider(null)->lookupFamily(bsn: self::RESIDENT, relations: ['partner'], sameAddressOnly: false);

		$this->assertSame(BrpPersonProvider::CAUSE_NO_INSTANCE_SECRET, $answer['cause']);
	}//end testWithoutInstanceConfigurationTheFamilyLookupDegradesForLackOfASecret()

	public function testAMockRegisterThatFailsFallsThroughToTheSource(): void {
		$mock = $this->createMock(BrpMockRegister::class);
		$mock->expects($this->once())->method('persons')->willThrowException(new RuntimeException('register down'));
		$this->router->method('sourceConfiguration')->willReturn(['mock' => true]);
		$this->router->expects($this->once())->method('callWithMeta')->willReturn(
			['body' => ['personen' => [['burgerservicenummer' => self::RESIDENT]]], 'meta' => ['status' => 200]]
		);

		$answer = $this->provider(null, $mock)->lookupByBsn(bsn: self::RESIDENT);

		$this->assertSame(1, $answer['total']);
		$this->assertSame(self::RESIDENT, $answer['results'][0]['burgerservicenummer']);
	}//end testAMockRegisterThatFailsFallsThroughToTheSource()

	public function testARelativeWithAPlainNameAndNoAddressObjectIsListedElsewhere(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$calls = 0;
		$this->router->method('callWithMeta')->willReturnCallback(
			static function ($provider, UpstreamRequest $request) use (&$calls): array {
				$calls++;
				if ($calls === 1) {
					return ['body' => ['personen' => [[
						'burgerservicenummer' => self::RESIDENT,
						'verblijfplaats' => ['adresseerbaarObjectIdentificatie' => '0363010000100100'],
						'partners' => [['burgerservicenummer' => '999991000']],
					]]], 'meta' => ['status' => 200]];
				}

				return ['body' => ['personen' => [[
					'burgerservicenummer' => '999991000',
					'naam' => '  Henk de Vries ',
					'verblijfplaats' => 'onbekend',
				]]], 'meta' => ['status' => 200]];
			}
		);

		$answer = $this->provider($config)->lookupFamily(bsn: self::RESIDENT, relations: ['partner'], sameAddressOnly: false);

		$this->assertSame(1, $answer['total']);
		$this->assertSame('Henk de Vries', $answer['results'][0]['name']);
		$this->assertFalse($answer['results'][0]['sameAddress']);
	}//end testARelativeWithAPlainNameAndNoAddressObjectIsListedElsewhere()
}//end class
