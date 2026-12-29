<?php

/**
 * The GitHub App JWT (openregister#2281): an RS256 token issued by the App id,
 * back-dated a minute and valid nine minutes, signed with the App's own key.
 *
 * Real signer with a real RSA key; the signature is checked with the public half.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\GitHubAppCredentialDocument;
use OCA\OpenRegister\Service\Credential\GitHubAppJwt;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(GitHubAppJwt::class)]
#[UsesClass(GitHubAppCredentialDocument::class)]
final class GitHubAppJwtTest extends TestCase {

	/**
	 * The fixed clock.
	 */
	private const NOW = 1_800_000_000;

	/**
	 * One RSA key for the whole test class; generating one is slow.
	 *
	 * @var OpenSSLAsymmetricKey|null
	 */
	private static ?OpenSSLAsymmetricKey $key = null;

	/**
	 * The test key.
	 *
	 * @return OpenSSLAsymmetricKey
	 */
	private static function key(): OpenSSLAsymmetricKey {
		if (self::$key === null) {
			$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
			self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
			self::$key = $key;
		}

		return self::$key;
	}//end key()

	/**
	 * The test key as PEM.
	 *
	 * @return string
	 */
	private static function pem(): string {
		$pem = '';
		openssl_pkey_export(self::key(), $pem);
		return $pem;
	}//end pem()

	/**
	 * Decode one base64url JWT part.
	 *
	 * @param string $part The encoded part.
	 *
	 * @return string
	 */
	private static function unUrl(string $part): string {
		return (string)base64_decode(strtr($part, '-_', '+/'));
	}//end unUrl()

	/**
	 * The JWT carries the RS256 header and the App's claims, unpadded base64url.
	 *
	 * @return void
	 */
	public function testTheJwtCarriesTheAppIdAndANineMinuteLifetime(): void {
		$jwt   = $this->signer()->sign(appId: '12345', privateKey: self::pem(), now: self::NOW, credentialId: 'cred-1');
		$parts = explode('.', $jwt);

		$this->assertCount(3, $parts);
		$this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode(self::unUrl($parts[0]), true));
		$this->assertSame(
			['iat' => self::NOW - 60, 'exp' => self::NOW + 540, 'iss' => '12345'],
			json_decode(self::unUrl($parts[1]), true)
		);
		$this->assertDoesNotMatchRegularExpression('/[=+\/]/', $jwt);
	}//end testTheJwtCarriesTheAppIdAndANineMinuteLifetime()

	/**
	 * The signature verifies with the public half of the App's key.
	 *
	 * @return void
	 */
	public function testTheSignatureVerifiesWithThePublicKey(): void {
		$jwt   = $this->signer()->sign(appId: '12345', privateKey: self::pem(), now: self::NOW, credentialId: 'cred-1');
		$parts = explode('.', $jwt);
		$public = openssl_pkey_get_details(self::key())['key'];

		$this->assertSame(
			1,
			openssl_verify($parts[0] . '.' . $parts[1], self::unUrl($parts[2]), $public, OPENSSL_ALGO_SHA256)
		);
	}//end testTheSignatureVerifiesWithThePublicKey()

	/**
	 * A key that cannot be read is refused: the log names the reason and the
	 * credential, never the key, and the caller only hears "Request not permitted".
	 *
	 * @return void
	 */
	public function testAnUnreadableKeyIsRefusedWithoutQuotingIt(): void {
		$broken = "-----BEGIN PRIVATE KEY-----\nbroken-secret\n-----END PRIVATE KEY-----";
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[GitHubAppInstallationTokens] refused: privateKey cannot be read',
			['credential' => 'cred-1']
		);

		try {
			$this->signer(logger: $logger)->sign(appId: '12345', privateKey: $broken, now: self::NOW, credentialId: 'cred-1');
			$this->fail('An unreadable key must be refused.');
		} catch (CredentialAccessDeniedException $exception) {
			$this->assertSame('Request not permitted', $exception->getMessage());
			$this->assertStringNotContainsString('broken-secret', $exception->getMessage());
		}
	}//end testAnUnreadableKeyIsRefusedWithoutQuotingIt()

	/**
	 * The signer, refusing through a credential document over the given logger.
	 *
	 * @param LoggerInterface|null $logger The logger; a silent double when null.
	 *
	 * @return GitHubAppJwt
	 */
	private function signer(?LoggerInterface $logger=null): GitHubAppJwt {
		$document = new GitHubAppCredentialDocument(logger: ($logger ?? $this->createMock(LoggerInterface::class)));

		return new GitHubAppJwt(document: $document);
	}//end signer()
}//end class
