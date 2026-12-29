<?php

/**
 * Tests for the HMAC check through CredentialHmacVerifier and the broker: guarded, audited, and the secret never leaves.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Credential\CredentialHmacVerifier
 * @covers \OCA\OpenRegister\Service\Credential\CredentialBrokerService
 */
class CredentialBrokerVerifyHmacTest extends TestCase {
	private const MESSAGE = '{"action":"opened","id":42}';

	/**
	 * The fixture whose broker and log the test reads.
	 *
	 * @var HmacBrokerFixture
	 */
	private HmacBrokerFixture $fixture;

	protected function setUp(): void {
		parent::setUp();
		$this->fixture = new HmacBrokerFixture();
	}//end setUp()

	public function testASignatureMadeWithTheSecretIsValid(): void {
		$verifier = $this->fixture->verifier(test: $this);

		$this->assertTrue($verifier->verifyHmac(check: $this->check()));
		$audit = $this->auditLines();
		$this->assertCount(1, $audit);
		$this->assertStringContainsString(HmacBrokerFixture::PLAIN, $audit[0]);
		$this->assertStringContainsString('"result":"valid"', $audit[0]);
		$this->assertStringContainsString('"actingUser":"alice"', $audit[0]);
		$this->assertSecretNeverLogged();
	}//end testASignatureMadeWithTheSecretIsValid()

	public function testAWrongSignatureIsInvalid(): void {
		$verifier = $this->fixture->verifier(test: $this);

		$this->assertFalse($verifier->verifyHmac(check: $this->check(given: hash_hmac('sha256', self::MESSAGE, 'guessed'))));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(message: self::MESSAGE . ' ')));
		$this->assertStringContainsString('"result":"invalid"', $this->auditLines()[0]);
		$this->assertSecretNeverLogged();
	}//end testAWrongSignatureIsInvalid()

	public function testNoStoredSecretMatchesNothing(): void {
		$verifier = $this->fixture->verifier(test: $this);

		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::UNSTORED)));
		$this->assertStringContainsString('"result":"invalid"', $this->auditLines()[0]);
	}//end testNoStoredSecretMatchesNothing()

	public function testWrongCredentialAppAndIdentityAreRefused(): void {
		$verifier = $this->fixture->verifier(test: $this);

		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: '99999999-9999-9999-9999-999999999999')));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::OTHER_APP)));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(appId: 'another-app')));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(actingUserId: 'bob')));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(actingUserId: ' ')));

		$audit = $this->auditLines();
		$this->assertCount(5, $audit);
		foreach ($audit as $line) {
			$this->assertStringContainsString('"result":"refused', $line);
		}

		$this->assertSecretNeverLogged();
	}//end testWrongCredentialAppAndIdentityAreRefused()

	public function testASessionDoesNotReplaceTheActingIdentity(): void {
		$verifier = $this->fixture->verifier(test: $this, sessionUid: 'bob');

		$this->assertTrue($verifier->verifyHmac(check: $this->check()));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(actingUserId: 'bob')));
	}//end testASessionDoesNotReplaceTheActingIdentity()

	public function testAProxyCredentialIsNeverUsed(): void {
		$verifier = $this->fixture->verifier(test: $this);

		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::PROXY)));
		$this->assertStringContainsString('not an inject-only credential', $this->auditLines()[0]);
	}//end testAProxyCredentialIsNeverUsed()

	public function testTheSelectorPicksTheKeyOutOfAStoredDocument(): void {
		$verifier  = $this->fixture->verifier(test: $this);
		$member  = new HmacSignature(
			scheme: new HmacScheme(secretSelector: 'jsonMember:webhookSecret'),
			message: self::MESSAGE,
			given: hash_hmac('sha256', self::MESSAGE, HmacBrokerFixture::SECRET)
		);
		$several = new HmacSignature(
			scheme: new HmacScheme(secretSelector: 'anyJsonValue'),
			message: self::MESSAGE,
			given: hash_hmac('sha256', self::MESSAGE, HmacBrokerFixture::SEVERAL_SECRETS['second'])
		);

		$this->assertTrue($verifier->verifyHmac(check: new HmacCheck(HmacBrokerFixture::DOCUMENT, 'openregister', 'alice', $member)));
		$this->assertTrue($verifier->verifyHmac(check: new HmacCheck(HmacBrokerFixture::SEVERAL, 'openregister', 'alice', $several)));
		$this->assertStringNotContainsString('PEM-KEY-MATERIAL', implode("\n", $this->fixture->logged));
		$this->assertSecretNeverLogged();
	}//end testTheSelectorPicksTheKeyOutOfAStoredDocument()

	/**
	 * A reference that is a credential's name resolves to the one credential of that name the
	 * acting identity may use; the uuid keeps working; the secret is never logged.
	 *
	 * @return void
	 */
	public function testANameResolvesToTheCredentialTheIdentityMayUse(): void {
		$verifier = $this->fixture->verifier(test: $this);
		$this->assertTrue($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::PLAIN_NAME)));
		$this->assertTrue($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::PLAIN_NAME, actingUserId: 'bob')));
		$this->assertTrue($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::PLAIN)));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::PLAIN_NAME, given: hash_hmac('sha256', self::MESSAGE, 'guessed'))));
		$this->assertSecretNeverLogged();
	}//end testANameResolvesToTheCredentialTheIdentityMayUse()

	/**
	 * A name two usable credentials share, and a name no credential has, are refused.
	 *
	 * @return void
	 */
	public function testAnAmbiguousOrUnknownNameIsRefused(): void {
		$verifier = $this->fixture->verifier(test: $this);
		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: HmacBrokerFixture::TWIN_NAME)));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: 'no-such-credential')));
		$this->assertFalse($verifier->verifyHmac(check: $this->check(credentialId: 'other-app-secret')));
		foreach ($this->auditLines() as $line) {
			$this->assertStringContainsString('"result":"refused', $line);
		}

		$this->assertSecretNeverLogged();
	}//end testAnAmbiguousOrUnknownNameIsRefused()

	/**
	 * A check against PLAIN for openregister as alice, signed with the secret unless told otherwise.
	 *
	 * @param string      $credentialId The credential.
	 * @param string      $appId        The app.
	 * @param string      $actingUserId The acting user.
	 * @param string|null $given        The claimed signature; the correct one when null.
	 * @param string      $message      The signed message.
	 *
	 * @return HmacCheck
	 */
	private function check(
		string $credentialId = HmacBrokerFixture::PLAIN,
		string $appId = 'openregister',
		string $actingUserId = 'alice',
		?string $given = null,
		string $message = self::MESSAGE,
	): HmacCheck {
		return new HmacCheck(
			credentialId: $credentialId,
			appId: $appId,
			actingUserId: $actingUserId,
			signature: new HmacSignature(
				scheme: new HmacScheme(),
				message: $message,
				given: ($given ?? hash_hmac('sha256', self::MESSAGE, HmacBrokerFixture::SECRET))
			)
		);
	}//end check()

	/**
	 * The audit lines written so far.
	 *
	 * @return list<string>
	 */
	private function auditLines(): array {
		return array_values(array_filter($this->fixture->logged, static fn (string $line): bool => str_contains($line, 'hmac verification')));
	}//end auditLines()

	/**
	 * The secret appears in no log line.
	 *
	 * @return void
	 */
	private function assertSecretNeverLogged(): void {
		$this->assertNotEmpty($this->fixture->logged);
		foreach ($this->fixture->logged as $line) {
			$this->assertStringNotContainsString(HmacBrokerFixture::SECRET, $line);
			foreach (HmacBrokerFixture::SEVERAL_SECRETS as $secret) {
				$this->assertStringNotContainsString($secret, $line);
			}
		}
	}//end assertSecretNeverLogged()
}//end class
