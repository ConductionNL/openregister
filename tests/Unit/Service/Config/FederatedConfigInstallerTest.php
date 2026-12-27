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
use OCA\OpenRegister\Service\Config\FederatedConfigInstaller;
use OCA\OpenRegister\Service\Config\FederatedConfigRuntime;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\FederatedTrustSettings;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Installing a bundle: the allowlist, the signature, the trust and the log.
 */
class FederatedConfigInstallerTest extends TestCase {

	/**
	 * The trust settings in the app config, by key.
	 *
	 * @var array<string, string>
	 */
	private array $values = ['federated_config_source_allowlist' => 'acme'];

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * The bundles the type was asked to install.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $installed = [];

	/**
	 * A fresh logger per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A signed, trusted bundle from an allowlisted source is prepared, installed and logged.
	 *
	 * @return void
	 */
	public function testATrustedBundleInstalls(): void {
		$this->logger->expects($this->once())->method('info')->with(
			$this->anything(),
			['actor' => '(no user)', 'type' => 'demo.type', 'source' => 'acme/configs']
		);

		$result = $this->installer(verdict: ['signed' => true, 'valid' => true, 'trusted' => true], enforced: true)->install(
			typeId: 'demo.type',
			bundle: ['x' => 1],
			source: 'acme/configs',
			prepare: static fn (array $bundle): array => $bundle + ['target' => 't1'],
			resolve: fn (string $id): IShareableConfigType => $this->type()
		);

		$this->assertSame(['installed' => 1], $result);
		$this->assertSame([['x' => 1, 'target' => 't1']], $this->installed);
	}//end testATrustedBundleInstalls()

	/**
	 * Each refusal names its reason, is logged as refused, and installs nothing.
	 *
	 * @return void
	 */
	public function testEachRefusalIsLoggedAndInstallsNothing(): void {
		$cases = [
			'not on this organisation' => ['source' => 'other/configs', 'verdict' => ['signed' => true, 'valid' => true, 'trusted' => true], 'enforced' => true],
			'tampered bundle' => ['source' => 'acme/x', 'verdict' => ['signed' => true, 'valid' => false, 'trusted' => true], 'enforced' => true],
			'is not trusted' => ['source' => 'acme/x', 'verdict' => ['signed' => true, 'valid' => true, 'trusted' => false], 'enforced' => true],
			'cannot be verified' => ['source' => 'acme/x', 'verdict' => ['signed' => false, 'valid' => false, 'trusted' => true], 'enforced' => false],
		];
		$this->logger->expects($this->exactly(count($cases)))->method('warning');
		foreach ($cases as $reason => $case) {
			try {
				$this->installer(verdict: $case['verdict'], enforced: $case['enforced'])->install(
					typeId: 'demo.type',
					bundle: ['x' => 1],
					source: $case['source'],
					prepare: null,
					resolve: fn (string $id): IShareableConfigType => $this->type()
				);
				$this->fail('Expected a refusal: ' . $reason);
			} catch (RuntimeException $e) {
				$this->assertStringContainsString($reason, $e->getMessage());
			}
		}

		$this->assertSame([], $this->installed);
	}//end testEachRefusalIsLoggedAndInstallsNothing()

	/**
	 * An unverifiable bundle installs once an administrator allowed unverified bundles.
	 *
	 * @return void
	 */
	public function testAnAllowedUnverifiedBundleInstalls(): void {
		$this->values['federated_config_allow_unverified_bundles'] = 'true';

		$this->installer(verdict: ['signed' => false, 'valid' => false, 'trusted' => true], enforced: false)->install(
			typeId: 'demo.type',
			bundle: ['x' => 2],
			source: 'acme',
			prepare: null,
			resolve: fn (string $id): IShareableConfigType => $this->type()
		);

		$this->assertSame([['x' => 2]], $this->installed);
	}//end testAnAllowedUnverifiedBundleInstalls()

	/**
	 * The installer, with a signer that gives the verdict and reports whether keys are enforced.
	 *
	 * @param array<string, bool> $verdict  The signature verdict.
	 * @param bool                $enforced Whether the organisation has trusted keys.
	 *
	 * @return FederatedConfigInstaller
	 */
	private function installer(array $verdict, bool $enforced): FederatedConfigInstaller {
		$signer = $this->createMock(BundleSigner::class);
		$signer->method('verify')->willReturn($verdict);
		$signer->method('enforced')->willReturn($enforced);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->values[$key] ?? $default));

		return new FederatedConfigInstaller(
			transport: new FederatedConfigTransport($this->createMock(CredentialBrokerService::class), $signer, $this->createMock(IClientService::class)),
			trust: new FederatedTrustSettings(appConfig: $config),
			runtime: new FederatedConfigRuntime($config, $this->logger)
		);
	}//end installer()

	/**
	 * A type that records what it installs.
	 *
	 * @return IShareableConfigType
	 */
	private function type(): IShareableConfigType {
		$installed = &$this->installed;
		return new class($installed) implements IShareableConfigType {
			/**
			 * @param array<int, array<string, mixed>> $installed The record of installs.
			 */
			public function __construct(private array &$installed) {
			}

			public function getId(): string {
				return 'demo.type';
			}

			public function getDisplayName(): string {
				return 'Demo';
			}

			public function getTopic(): string {
				return 'demo-topic';
			}

			public function serialise(array $selection): array {
				return [];
			}

			public function deserialise(array $bundle): array {
				$this->installed[] = $bundle;
				return ['installed' => count($this->installed)];
			}
		};
	}//end type()
}//end class
