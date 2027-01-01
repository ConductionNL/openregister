<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Config\GitHubRepoRead;
use OCA\OpenRegister\Service\Credential\OutsideVaultConnection;
use OCA\OpenRegister\Service\Credential\VaultReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Paths and names that end up in an outside request (a vault path, a vault
 * mount, a GitHub owner or repository) are plain: a trailing newline or any
 * other control character is refused before a request is built.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-can-reference-a-secret-held-in-an-outside-vault
 */
#[CoversClass(VaultReference::class)]
#[CoversClass(OutsideVaultConnection::class)]
#[CoversClass(GitHubRepoRead::class)]
final class OutsidePathShapesTest extends TestCase {

	public function testPlainVaultPathsAndMountsAreAccepted(): void {
		$this->assertSame('integriq/zaaksysteem', (new VaultReference('conn-1', 'integriq/zaaksysteem', 'password'))->path);
		$this->assertSame('kv-v2/apps', (new OutsideVaultConnection('https://vault.example', 'token', 'hvs.x', null, 'kv-v2/apps'))->mount);
	}//end testPlainVaultPathsAndMountsAreAccepted()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badPaths(): array {
		return [
			'a trailing newline' => ["apps/a\n"],
			'a newline between segments' => ["apps\n/a"],
			'a space' => ['apps/a b'],
			'a leading slash' => ['/apps/a'],
			'a trailing slash' => ['apps/a/'],
			'a parent segment' => ['apps/../root'],
			'empty' => [''],
		];
	}//end badPaths()

	#[DataProvider('badPaths')]
	public function testAVaultPathThatIsNotPlainIsRefused(string $path): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A vault path is a plain relative path');
		new VaultReference('conn-1', $path, 'password');
	}//end testAVaultPathThatIsNotPlainIsRefused()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function badMounts(): array {
		return [
			'a trailing newline' => ["secret\n"],
			'a dot' => ['kv.v2'],
			'a leading slash' => ['/secret'],
			'empty' => [''],
		];
	}//end badMounts()

	#[DataProvider('badMounts')]
	public function testAVaultMountThatIsNotPlainIsRefused(string $mount): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The vault mount must be a plain path');
		new OutsideVaultConnection('https://vault.example', 'token', 'hvs.x', null, $mount);
	}//end testAVaultMountThatIsNotPlainIsRefused()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function badRepositories(): array {
		return [
			'an owner with a newline' => ["acme\n/pack", ''],
			'a name with a newline inside' => ["acme/pack\n\n/x", ''],
			'a ref with a newline inside' => ['acme/pack', "main\nx"],
		];
	}//end badRepositories()

	#[DataProvider('badRepositories')]
	public function testAGitHubCoordinateWithANewlineIsRefused(string $repo, string $ref): void {
		$this->expectException(RuntimeException::class);
		GitHubRepoRead::of(repo: $repo, ref: $ref);
	}//end testAGitHubCoordinateWithANewlineIsRefused()
}//end class
