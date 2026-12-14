<?php

/**
 * FederatedConfigService::install(): the prepare step runs on the vouched-for bundle, after the checks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\Config\ShareableConfigTypeRegistry;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(FederatedConfigService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigTransport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Config\FederatedConfigRuntime::class)]
final class FederatedConfigInstallPrepareTest extends TestCase {

	/**
	 * What the type was asked to import.
	 *
	 * @var array<int, array>
	 */
	private array $imported = [];

	public function testPrepareRunsOnTheBundleAndTheTypeImportsItsResult(): void {
		$seen   = [];
		$result = $this->service(valid: true)->install(
			typeId: 'demo.type',
			bundle: ['a' => 1],
			source: 'ConductionNL/pack',
			prepare: static function (array $bundle) use (&$seen): array {
				$seen[] = $bundle;
				return $bundle + ['target' => 't1'];
			}
		);

		self::assertSame([['a' => 1]], $seen);
		self::assertSame([['a' => 1, 'target' => 't1']], $this->imported);
		self::assertSame(['installed' => ['x']], $result);
	}

	public function testPrepareNeverRunsForASourceOffTheAllowlist(): void {
		$ran = false;
		try {
			$this->service(valid: true)->install(
				typeId: 'demo.type',
				bundle: [],
				source: 'evil/repo',
				prepare: static function (array $bundle) use (&$ran): array {
					$ran = true;
					return $bundle;
				}
			);
			self::fail('An install from a source off the allowlist must be refused.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('allowlist', $e->getMessage());
		}

		self::assertFalse($ran);
		self::assertSame([], $this->imported);
	}

	public function testPrepareNeverRunsForATamperedBundle(): void {
		$ran = false;
		try {
			$this->service(valid: false)->install(
				typeId: 'demo.type',
				bundle: [],
				source: 'ConductionNL/pack',
				prepare: static function (array $bundle) use (&$ran): array {
					$ran = true;
					return $bundle;
				}
			);
			self::fail('A tampered bundle must be refused.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('signature', $e->getMessage());
		}

		self::assertFalse($ran);
	}

	public function testWithoutPrepareTheBundleIsImportedAsGiven(): void {
		$this->service(valid: true)->install(typeId: 'demo.type', bundle: ['b' => 2], source: 'ConductionNL/pack');

		self::assertSame([['b' => 2]], $this->imported);
	}

	/**
	 * A service allowlisting ConductionNL, whose signer answers a signed bundle as valid or tampered.
	 *
	 * @param bool $valid Whether the signature verifies.
	 *
	 * @return FederatedConfigService
	 */
	private function service(bool $valid): FederatedConfigService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'federated_config_allow_unverified_bundles' ? 'true' : 'ConductionNL')
		);

		$signer = $this->createMock(BundleSigner::class);
		$signer->method('verify')->willReturn(['signed' => true, 'valid' => $valid, 'trusted' => true, 'publicKey' => 'k']);

		$imported = &$this->imported;
		$type     = $this->createMock(IShareableConfigType::class);
		$type->method('deserialise')->willReturnCallback(
			static function (array $bundle) use (&$imported): array {
				$imported[] = $bundle;
				return ['installed' => ['x']];
			}
		);
		$registry = $this->createMock(ShareableConfigTypeRegistry::class);
		$registry->method('get')->willReturn($type);

		return new FederatedConfigService(
			new FederatedConfigTransport($this->createMock(CredentialBrokerService::class), $signer, $this->createMock(IClientService::class)),
			$registry,
			new \OCA\OpenRegister\Service\Config\FederatedConfigRuntime($config, $this->createMock(LoggerInterface::class))
		);
	}
}
