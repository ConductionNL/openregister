<?php

/**
 * Unit tests for the connection details of an outside vault.
 *
 * The address must be http or https with a host, the login a token or AppRole
 * (with a role id), the mount a plain path, and the secret never shows in a dump.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\OutsideVaultConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(OutsideVaultConnection::class)]
final class OutsideVaultConnectionTest extends TestCase {

	public function testATokenConnectionKeepsItsDetailsAndTrimsTheAddress(): void {
		$vault = new OutsideVaultConnection(baseUrl: 'https://vault.example.org:8200/', authMethod: OutsideVaultConnection::AUTH_TOKEN, secret: 's3cret');

		$this->assertSame('https://vault.example.org:8200', $vault->address());
		$this->assertSame('token', $vault->authMethod);
		$this->assertSame('s3cret', $vault->secret);
		$this->assertNull($vault->roleId);
		$this->assertSame('secret', $vault->mount);
	}//end testATokenConnectionKeepsItsDetailsAndTrimsTheAddress()

	public function testAnAppRoleConnectionWithANestedMountIsAccepted(): void {
		$vault = new OutsideVaultConnection(
			baseUrl: 'HTTP://vault.local',
			authMethod: OutsideVaultConnection::AUTH_APPROLE,
			secret: 'secret-id',
			roleId: 'role-1',
			mount: 'kv/open_register-2'
		);

		$this->assertSame('HTTP://vault.local', $vault->address());
		$this->assertSame('role-1', $vault->roleId);
		$this->assertSame('kv/open_register-2', $vault->mount);
	}//end testAnAppRoleConnectionWithANestedMountIsAccepted()

	public function testADumpLeavesTheSecretOut(): void {
		$vault = new OutsideVaultConnection(baseUrl: 'https://vault.example.org', authMethod: 'approle', secret: 'do-not-show', roleId: 'r');

		$expected = ['baseUrl' => 'https://vault.example.org', 'authMethod' => 'approle', 'roleId' => 'r', 'mount' => 'secret'];
		$this->assertSame($expected, $vault->__debugInfo());
		$this->assertStringNotContainsString('do-not-show', print_r($vault, true));
	}//end testADumpLeavesTheSecretOut()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string|null, 3: string}>
	 */
	public static function refused(): array {
		return [
			'ftp address'           => ['ftp://vault.example.org', 'token', null, 'secret'],
			'address without host'  => ['https://', 'token', null, 'secret'],
			'no scheme'             => ['vault.example.org', 'token', null, 'secret'],
			'unknown login'         => ['https://vault.example.org', 'userpass', null, 'secret'],
			'approle without role'  => ['https://vault.example.org', 'approle', '  ', 'secret'],
			'approle with null role' => ['https://vault.example.org', 'approle', null, 'secret'],
			'mount climbs up'       => ['https://vault.example.org', 'token', null, '../secret'],
			'mount with slash end'  => ['https://vault.example.org', 'token', null, 'kv/'],
			'empty mount'           => ['https://vault.example.org', 'token', null, ''],
		];
	}//end refused()

	#[DataProvider('refused')]
	public function testAMalformedConnectionIsRefused(string $baseUrl, string $authMethod, ?string $roleId, string $mount): void {
		$this->expectException(InvalidArgumentException::class);

		new OutsideVaultConnection(baseUrl: $baseUrl, authMethod: $authMethod, secret: 'x', roleId: $roleId, mount: $mount);
	}//end testAMalformedConnectionIsRefused()
}//end class
