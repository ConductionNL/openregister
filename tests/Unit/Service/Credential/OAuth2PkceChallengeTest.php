<?php

/**
 * Direct tests for OAuth2StateService::challengeFor(): the PKCE S256 code challenge (RFC 7636).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Credential\OAuth2StateService;
use OCP\Security\ICredentialsManager;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2StateService::class)]
final class OAuth2PkceChallengeTest extends TestCase {

	/**
	 * The service, with collaborators challengeFor never touches.
	 *
	 * @return OAuth2StateService
	 */
	private function service(): OAuth2StateService {
		return new OAuth2StateService(
			$this->createMock(ICrypto::class),
			$this->createMock(ICredentialsManager::class),
			$this->createMock(ISecureRandom::class)
		);
	}//end service()

	/**
	 * The RFC 7636 appendix B example gives its published challenge.
	 *
	 * @return void
	 */
	public function testTheRfc7636ExampleGivesItsChallenge(): void {
		$this->assertSame(
			'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
			$this->service()->challengeFor('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk')
		);
	}//end testTheRfc7636ExampleGivesItsChallenge()

	/**
	 * The challenge is base64url without padding: 43 characters from the URL-safe alphabet.
	 *
	 * @return void
	 */
	public function testTheChallengeIsUnpaddedBase64Url(): void {
		foreach (['a', str_repeat('x', 128), 'verifier-with+/=chars'] as $verifier) {
			$challenge = $this->service()->challengeFor($verifier);

			$this->assertSame(1, preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge), $challenge);
			$this->assertSame(hash('sha256', $verifier, true), base64_decode(strtr($challenge, '-_', '+/') . '='));
		}
	}//end testTheChallengeIsUnpaddedBase64Url()

	/**
	 * A challenge whose plain base64 has + and / gets - and _ instead.
	 *
	 * @return void
	 */
	public function testPlusAndSlashAreReplaced(): void {
		// Search a short verifier whose digest's base64 carries both + and /.
		$verifier = null;
		for ($n = 0; $n < 1000 && $verifier === null; $n++) {
			$plain = base64_encode(hash('sha256', (string) $n, true));
			if (str_contains($plain, '+') === true && str_contains($plain, '/') === true) {
				$verifier = (string) $n;
			}
		}

		$this->assertNotNull($verifier);
		$this->assertSame(
			rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
			$this->service()->challengeFor($verifier)
		);
		$this->assertStringNotContainsString('+', $this->service()->challengeFor($verifier));
		$this->assertStringNotContainsString('/', $this->service()->challengeFor($verifier));
	}//end testPlusAndSlashAreReplaced()
}//end class
