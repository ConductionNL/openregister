<?php

/**
 * FederatedConfigTrust: the trust settings and the checks before a bundle install.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the federated config trust settings.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigTrust;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

class FederatedConfigTrustTest extends TestCase {

	/**
	 * The stored app-config values, by key.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	private BundleSigner&MockObject $signer;

	private FederatedConfigTrust $trust;

	protected function setUp(): void {
		$this->stored = [];
		$appConfig    = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($app === 'openregister' ? ($this->stored[$key] ?? $default) : $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$this->signer = $this->createMock(originalClassName: BundleSigner::class);
		$this->trust  = new FederatedConfigTrust(appConfig: $appConfig, signer: $this->signer);
	}

	public function testConfigReadsEveryFieldFromItsKey(): void {
		$this->stored = [
			'federated_config_source_allowlist' => 'ConductionNL',
			'federated_config_trusted_keys' => 'k1,k2',
			'federated_config_publish_groups' => 'admin',
			'federated_config_install_groups' => 'editors',
			'federated_config_allow_unverified_bundles' => 'true',
		];

		$this->assertSame(
			expected: [
				'sourceAllowlist' => 'ConductionNL',
				'trustedKeys' => 'k1,k2',
				'publishGroups' => 'admin',
				'installGroups' => 'editors',
				'allowUnverifiedBundles' => 'true',
			],
			actual: $this->trust->config()
		);
	}

	public function testSetTrimsAndStoresUnderTheFieldsKey(): void {
		$this->trust->set(field: 'publishGroups', value: '  admin,editors ');

		$this->assertSame(expected: ['federated_config_publish_groups' => 'admin,editors'], actual: $this->stored);
	}

	public function testSetRefusesAnUnknownField(): void {
		$this->expectException(exception: UnexpectedValueException::class);
		$this->expectExceptionMessage(message: 'Unknown trust setting "nope".');

		$this->trust->set(field: 'nope', value: 'x');
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function allowances(): array {
		return [
			'one' => ['1', 'true'],
			'true' => ['TRUE', 'true'],
			'padded' => [' true ', 'true'],
			'zero' => ['0', ''],
			'other' => ['yes', ''],
		];
	}

	#[DataProvider('allowances')]
	public function testSetStoresTheAllowanceAsTrueOrEmpty(string $sent, string $stored): void {
		$this->trust->set(field: 'allowUnverifiedBundles', value: $sent);

		$this->assertSame(expected: $stored, actual: $this->stored['federated_config_allow_unverified_bundles']);
	}

	public function testTrustKeyAppendsOnceAndIgnoresBlanks(): void {
		$this->stored['federated_config_trusted_keys'] = 'k1, k2';

		$this->trust->trustKey(publicKey: ' k3 ');
		$this->trust->trustKey(publicKey: 'k1');
		$this->trust->trustKey(publicKey: '   ');

		$this->assertSame(expected: 'k1,k2,k3', actual: $this->stored['federated_config_trusted_keys']);
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function sources(): array {
		return [
			'exact repo' => ['ConductionNL/a, other/b', 'other/b', true],
			'org covers its repos' => ['ConductionNL', 'ConductionNL/anything', true],
			'org prefix is not a match' => ['Conduction', 'ConductionNL/anything', false],
			'not listed' => ['ConductionNL', 'Someone/else', false],
			'empty allowlist allows nothing' => ['', 'ConductionNL/a', false],
			'empty source never' => ['ConductionNL', '', false],
		];
	}

	#[DataProvider('sources')]
	public function testAllowsFollowsTheAllowlist(string $allowlist, string $source, bool $allowed): void {
		$this->stored['federated_config_source_allowlist'] = $allowlist;

		$this->assertSame(expected: $allowed, actual: $this->trust->allows(source: $source));
	}

	public function testVouchForRefusesASourceOffTheAllowlistBeforeVerifying(): void {
		$this->signer->expects($this->never())->method('verify');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Source "Someone/else" is not on this organisation\'s allowlist.');

		$this->trust->vouchFor(bundle: ['a' => 1], source: 'Someone/else');
	}

	public function testVouchForRefusesATamperedSignature(): void {
		$this->stored['federated_config_source_allowlist'] = 'ConductionNL';
		$this->signer->method('verify')->willReturn(['signed' => true, 'valid' => false, 'trusted' => true]);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Bundle signature is invalid');

		$this->trust->vouchFor(bundle: ['a' => 1], source: 'ConductionNL/a');
	}

	public function testVouchForRefusesAnUntrustedPublisher(): void {
		$this->stored['federated_config_source_allowlist'] = 'ConductionNL';
		$this->signer->method('verify')->willReturn(['signed' => true, 'valid' => true, 'trusted' => false]);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Bundle publisher key is not trusted by this organisation.');

		$this->trust->vouchFor(bundle: ['a' => 1], source: 'ConductionNL/a');
	}

	public function testVouchForRefusesAnUnverifiableBundleWithoutTheAllowance(): void {
		$this->stored['federated_config_source_allowlist'] = 'ConductionNL';
		$this->signer->method('verify')->willReturn(['signed' => false, 'valid' => false, 'trusted' => true]);
		$this->signer->method('enforced')->willReturn(false);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'This organisation has no trusted publisher keys');

		$this->trust->vouchFor(bundle: ['a' => 1], source: 'ConductionNL/a');
	}

	public function testVouchForPassesAnUnverifiableBundleWithTheAllowance(): void {
		$this->stored['federated_config_source_allowlist']         = 'ConductionNL';
		$this->stored['federated_config_allow_unverified_bundles'] = 'true';
		$this->signer->expects($this->once())->method('verify')->with(['a' => 1])->willReturn(['signed' => false, 'valid' => false, 'trusted' => true]);
		$this->signer->method('enforced')->willReturn(false);

		$this->trust->vouchFor(bundle: ['a' => 1], source: 'ConductionNL/a');

		$this->addToAssertionCount(count: 1);
	}

	public function testVouchForPassesAVerifiedBundleWhenKeysAreEnforced(): void {
		$this->stored['federated_config_source_allowlist'] = 'ConductionNL';
		$this->signer->method('verify')->willReturn(['signed' => true, 'valid' => true, 'trusted' => true]);
		$this->signer->method('enforced')->willReturn(true);

		$this->trust->vouchFor(bundle: ['a' => 1], source: 'ConductionNL/a');

		$this->addToAssertionCount(count: 1);
	}
}
