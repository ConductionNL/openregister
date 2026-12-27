<?php

/**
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigParts;
use OCA\OpenRegister\Service\Config\FederatedConfigRuntime;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The parts are built over the engine's own runtime.
 */
class FederatedConfigPartsTest extends TestCase {

	/**
	 * The trust settings read the runtime's app config, and the installer applies them.
	 *
	 * @return void
	 */
	public function testThePartsShareTheRuntimeSettings(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'federated_config_source_allowlist' ? 'acme' : $default)
		);
		$signer = $this->createMock(BundleSigner::class);
		$signer->method('verify')->willReturn(['signed' => true, 'valid' => true, 'trusted' => true]);
		$signer->method('enforced')->willReturn(true);

		$parts = new FederatedConfigParts(
			transport: new FederatedConfigTransport($this->createMock(CredentialBrokerService::class), $signer, $this->createMock(IClientService::class)),
			runtime: new FederatedConfigRuntime($config, new NullLogger())
		);

		$this->assertTrue($parts->trust->allowsSource(source: 'acme/configs'));
		$this->assertFalse($parts->trust->allowsSource(source: 'other/configs'));
		$this->assertSame([], $parts->fetcher->cards(topic: ' ', credentialId: null, identity: \OCA\OpenRegister\Service\Config\BrokerIdentity::of()));
	}//end testThePartsShareTheRuntimeSettings()
}//end class
