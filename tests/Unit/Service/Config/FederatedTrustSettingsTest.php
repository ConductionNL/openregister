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

use OCA\OpenRegister\Service\Config\FederatedTrustSettings;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The trust settings: the allowlist, the trusted keys and the unverified-bundle switch.
 */
class FederatedTrustSettingsTest extends TestCase {

	/**
	 * The app config values, by key.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	/**
	 * An empty allowlist allows nothing; an entry covers itself and the repos under it.
	 *
	 * @return void
	 */
	public function testTheAllowlistCoversOwnersAndRepos(): void {
		$trust = $this->trust();
		$this->assertFalse($trust->allowsSource(source: 'acme/configs'));

		$trust->set(field: 'sourceAllowlist', value: ' acme , other/one ');
		$this->assertTrue($trust->allowsSource(source: 'acme'));
		$this->assertTrue($trust->allowsSource(source: 'acme/configs'));
		$this->assertTrue($trust->allowsSource(source: 'other/one'));
		$this->assertFalse($trust->allowsSource(source: 'acmecorp/configs'));
		$this->assertFalse($trust->allowsSource(source: 'other/two'));
		$this->assertFalse($trust->allowsSource(source: ''));
	}//end testTheAllowlistCoversOwnersAndRepos()

	/**
	 * A trusted key is added once, and a blank key is ignored.
	 *
	 * @return void
	 */
	public function testAKeyIsTrustedOnce(): void {
		$trust = $this->trust();
		$trust->trustKey(publicKey: ' key-a ');
		$trust->trustKey(publicKey: 'key-b');
		$trust->trustKey(publicKey: 'key-a');
		$trust->trustKey(publicKey: '  ');

		$this->assertSame('key-a,key-b', $trust->config()['trustedKeys']);
	}//end testAKeyIsTrustedOnce()

	/**
	 * The unverified switch stores only `true` or empty, and an unknown field is refused.
	 *
	 * @return void
	 */
	public function testTheUnverifiedSwitchAndUnknownFields(): void {
		$trust = $this->trust();
		$this->assertFalse($trust->allowsUnverified());

		$trust->set(field: 'allowUnverifiedBundles', value: '1');
		$this->assertTrue($trust->allowsUnverified());
		$this->assertSame('true', $trust->config()['allowUnverifiedBundles']);

		$trust->set(field: 'allowUnverifiedBundles', value: 'yes please');
		$this->assertFalse($trust->allowsUnverified());

		$this->expectException(UnexpectedValueException::class);
		$trust->set(field: 'adminPassword', value: 'x');
	}//end testTheUnverifiedSwitchAndUnknownFields()

	/**
	 * The settings over an in-memory app config.
	 *
	 * @return FederatedTrustSettings
	 */
	private function trust(): FederatedTrustSettings {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->values[$key] ?? $default));
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->values[$key] = $value;
			return true;
		});

		return new FederatedTrustSettings(appConfig: $config);
	}//end trust()
}//end class
