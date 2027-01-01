<?php

/**
 * Unit tests for VaultReference, a credential's outside-vault reference.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-can-reference-a-secret-held-in-an-outside-vault
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\VaultReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VaultReferenceTest extends TestCase {

	public function testAWellFormedReferenceKeepsItsParts(): void {
		$reference = new VaultReference(connection: 'conn-uuid', path: 'integriq/zaaksysteem', key: 'password');

		$this->assertSame('conn-uuid', $reference->connection);
		$this->assertSame('integriq/zaaksysteem', $reference->path);
		$this->assertSame('password', $reference->key);
	}

	public function testFromArrayReadsTheStoredVaultRef(): void {
		$reference = VaultReference::fromArray(['connection' => 'conn-uuid', 'path' => 'apps/v1.2_x-y', 'key' => 'token']);

		$this->assertSame('conn-uuid', $reference->connection);
		$this->assertSame('apps/v1.2_x-y', $reference->path);
		$this->assertSame('token', $reference->key);
	}

	public function testFromArrayRefusesAMissingPart(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A vault reference names its connection and key');

		VaultReference::fromArray(['path' => 'integriq/zaaksysteem', 'key' => 'password']);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function blankConnectionOrKey(): array {
		return [
			'empty connection' => ['', 'password'],
			'whitespace connection' => ['  ', 'password'],
			'empty key' => ['conn-uuid', ''],
			'whitespace key' => ['conn-uuid', "\t"],
		];
	}

	#[DataProvider('blankConnectionOrKey')]
	public function testABlankConnectionOrKeyIsRefused(string $connection, string $key): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A vault reference names its connection and key');

		new VaultReference(connection: $connection, path: 'integriq/zaaksysteem', key: $key);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function pathsThatLeaveTheMount(): array {
		return [
			'empty' => [''],
			'absolute' => ['/etc/passwd'],
			'parent step' => ['integriq/../secret'],
			'leading parent' => ['../secret'],
			'current directory' => ['./secret'],
			'trailing dot' => ['integriq/.'],
			'trailing slash' => ['integriq/'],
			'double slash' => ['integriq//secret'],
			'space' => ['integriq/zaak systeem'],
			'trailing newline' => ["integriq/secret\n"],
			'backslash' => ['integriq\\secret'],
		];
	}

	#[DataProvider('pathsThatLeaveTheMount')]
	public function testAPathThatIsNotAPlainRelativePathIsRefused(string $path): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A vault path is a plain relative path');

		new VaultReference(connection: 'conn-uuid', path: $path, key: 'password');
	}

	public function testADotInsideASegmentIsAllowed(): void {
		$reference = new VaultReference(connection: 'conn-uuid', path: 'team.a/..hidden-not/v..2', key: 'password');

		$this->assertSame('team.a/..hidden-not/v..2', $reference->path);
	}
}
