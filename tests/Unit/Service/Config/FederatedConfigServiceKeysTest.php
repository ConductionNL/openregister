<?php

/**
 * FederatedConfigService: this instance's public key, and trusting a publisher key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\ShareableConfigTypeRegistry;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Config\FederatedConfigService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigTransport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigRuntime::class)]
class FederatedConfigServiceKeysTest extends TestCase {

	private IAppConfig&MockObject $config;

	private BundleSigner&MockObject $signer;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = $this->createMock(IAppConfig::class);
		$this->signer = $this->createMock(BundleSigner::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return FederatedConfigService The service.
	 */
	private function service(): FederatedConfigService {
		return new FederatedConfigService(
			new FederatedConfigTransport($this->createMock(CredentialBrokerService::class), $this->signer, $this->createMock(IClientService::class)),
			$this->createMock(ShareableConfigTypeRegistry::class),
			new \OCA\OpenRegister\Service\Config\FederatedConfigRuntime($this->config, $this->createMock(LoggerInterface::class))
		);
	}//end service()

	/**
	 * The public key is the signer's.
	 *
	 * @return void
	 */
	public function testThePublicKeyIsTheSigners(): void {
		$this->signer->expects($this->once())->method('publicKey')->willReturn('ed25519:abc');

		$this->assertSame('ed25519:abc', $this->service()->publicKey());
	}//end testThePublicKeyIsTheSigners()

	/**
	 * A blank key is not trusted and nothing is written.
	 *
	 * @return void
	 */
	public function testABlankKeyIsNotTrusted(): void {
		$this->config->expects($this->never())->method('getValueString');
		$this->config->expects($this->never())->method('setValueString');

		$this->service()->trustPublisherKey("  \n");
	}//end testABlankKeyIsNotTrusted()

	/**
	 * A new key is added to the trusted keys once; a known key is not repeated.
	 *
	 * @return void
	 */
	public function testANewKeyIsAddedOnce(): void {
		$this->config->method('getValueString')->willReturn('key-a, key-b');
		$written = [];
		$this->config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$written): bool {
				$written[] = [$key, $value];
				return true;
			}
		);

		$this->service()->trustPublisherKey(' key-c ');
		$this->service()->trustPublisherKey('key-a');

		$this->assertSame(
			[['federated_config_trusted_keys', 'key-a,key-b,key-c'], ['federated_config_trusted_keys', 'key-a,key-b']],
			$written
		);
	}//end testANewKeyIsAddedOnce()
}//end class
