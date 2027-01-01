<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\TenantLogRedactor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The secret lists TenantLogRedactor reads from tenant-log-secrets.json: the
 * key fragments, and the value patterns byte for byte as they were written
 * in PHP, each one matching the secret it is there for.
 */
#[CoversClass(\OCA\OpenRegister\Service\TenantLogRedactor::class)]
class TenantLogSecretsFileTest extends TestCase {

	/**
	 * @param string $list The list's key in the JSON file
	 *
	 * @return array<int, string>
	 */
	private static function secrets(string $list): array {
		return (new ReflectionMethod(TenantLogRedactor::class, 'secrets'))->invoke(null, $list);
	}

	public function testTheKeyFragmentsCoverEveryNameASecretTravelsUnder(): void {
		$this->assertSame(
			[
				'token', 'password', 'passwd', 'secret', 'credential', 'authorization', 'apikey', 'api_key',
				'private_key', 'privatekey', 'client_secret', 'clientsecret', 'bearer', 'session_key', 'signature',
			],
			self::secrets('keyFragments')
		);
	}

	public function testTheValuePatternsAreTheRegularExpressionsAsWrittenInPhp(): void {
		$this->assertSame(
			[
				'/\bBearer\s+[A-Za-z0-9\-._~+\/]{8,}=*/i',
				'/\bBasic\s+[A-Za-z0-9+\/]{8,}=*/i',
				'/\beyJ[A-Za-z0-9\-_]{4,}\.[A-Za-z0-9\-_]{4,}\.[A-Za-z0-9\-_]{4,}\b/',
				'/:\/\/[^\/\s:@]+:[^\/\s@]+@/',
			],
			self::secrets('valuePatterns')
		);
	}

	public function testEachValuePatternMatchesTheSecretItIsThereFor(): void {
		$secrets = [
			'Authorization: Bearer abcdefgh12345678',
			'Authorization: Basic dXNlcjpwYXNzd29yZA==',
			'eyJhbGciOi.eyJzdWIiOi.c2lnbmF0dXJl',
			'https://user:secret@example.invalid/path',
		];

		foreach (self::secrets('valuePatterns') as $index => $pattern) {
			$this->assertSame(1, preg_match($pattern, $secrets[$index]), $pattern);
			$this->assertSame(0, preg_match($pattern, 'a plain log line without a secret'), $pattern);
		}
	}
}
