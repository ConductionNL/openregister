<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\FederatedConfigTrust;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The trust settings of federated configuration sharing, over an in-memory app config.
 */
final class FederatedConfigTrustTest extends TestCase {

	private IAppConfig&MockObject $appConfig;

	/** @var array<string, string> */
	private array $stored = [];

	protected function setUp(): void {
		$this->stored = [];
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->stored[$key] ?? $default
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
	}//end setUp()

	private function trust(): FederatedConfigTrust {
		return new FederatedConfigTrust(appConfig: $this->appConfig);
	}//end trust()

	public function testSettingsListEveryFieldEmptyByDefault(): void {
		$this->assertSame(
			['sourceAllowlist' => '', 'trustedKeys' => '', 'publishGroups' => '', 'installGroups' => '', 'allowUnverifiedBundles' => ''],
			$this->trust()->settings()
		);
	}//end testSettingsListEveryFieldEmptyByDefault()

	public function testAnUnknownFieldIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->trust()->set(field: 'nope', value: 'x');
	}//end testAnUnknownFieldIsRefused()

	public function testTheUnverifiedAllowanceIsStoredAsTrueOrEmpty(): void {
		$trust = $this->trust();
		$trust->set(field: 'allowUnverifiedBundles', value: ' TRUE ');
		$this->assertTrue($trust->allowsUnverified());
		$trust->set(field: 'allowUnverifiedBundles', value: 'yes');
		$this->assertFalse($trust->allowsUnverified());
		$this->assertSame('', $trust->settings()['allowUnverifiedBundles']);
	}//end testTheUnverifiedAllowanceIsStoredAsTrueOrEmpty()

	public function testATrustedKeyIsAddedOnce(): void {
		$trust = $this->trust();
		$trust->trustKey(publicKey: ' key-a ');
		$trust->trustKey(publicKey: 'key-a');
		$trust->trustKey(publicKey: 'key-b');
		$trust->trustKey(publicKey: '  ');
		$this->assertSame('key-a,key-b', $trust->settings()['trustedKeys']);
	}//end testATrustedKeyIsAddedOnce()

	public function testTheAllowlistCoversASourceAndItsSubpaths(): void {
		$trust = $this->trust();
		$this->assertFalse($trust->allows(source: 'github.com/acme'));
		$trust->set(field: 'sourceAllowlist', value: 'github.com/acme, github.com/other');
		$this->assertTrue($trust->allows(source: 'github.com/acme'));
		$this->assertTrue($trust->allows(source: 'github.com/acme/configs'));
		$this->assertFalse($trust->allows(source: 'github.com/acmecorp'));
		$this->assertFalse($trust->allows(source: ''));
	}//end testTheAllowlistCoversASourceAndItsSubpaths()
}//end class
