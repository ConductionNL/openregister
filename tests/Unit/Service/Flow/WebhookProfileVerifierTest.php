<?php

/**
 * Tests for WebhookProfileVerifier and WebhookVerificationProfile: provider schemes are profiles, not code.
 *
 * The GitHub, Jira and Tempo signing conventions appear here as configuration only,
 * with synthetic secrets and bodies.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerHmacInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck;
use OCA\OpenRegister\Service\Flow\WebhookCall;
use OCA\OpenRegister\Service\Flow\WebhookProfileVerifier;
use OCA\OpenRegister\Service\Flow\WebhookVerificationProfile;
use OCA\OpenRegister\Tests\Unit\Service\Credential\HmacBrokerFixture;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\WebhookProfileVerifier::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\WebhookVerificationProfile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\WebhookCall::class)]
class WebhookProfileVerifierTest extends TestCase {
	private const BODY = '{"event":"synthetic","id":42}';

	private const NOW = 1766260000;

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

	public function testAGitHubStyleProfileVerifies(): void {
		$profile = $this->profile(['header' => 'X-Hub-Signature-256', 'prefix' => 'sha256=']);
		$signed  = ['x-hub-signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)];

		$this->assertTrue($this->verify($profile, self::BODY, $signed));
		$this->assertFalse($this->verify($profile, self::BODY . ' ', $signed));
		$this->assertFalse($this->verify($profile, self::BODY, ['x-hub-signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, 'guessed')]));
		$this->assertFalse($this->verify($profile, self::BODY, ['x-hub-signature-256' => hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)]));
		$this->assertFalse($this->verify($profile, self::BODY, []));
		$this->assertSecretNeverLogged();
	}//end testAGitHubStyleProfileVerifies()

	public function testAJiraStyleProfileVerifies(): void {
		$profile = $this->profile(['header' => 'X-Hub-Signature', 'prefix' => 'sha256=']);

		$this->assertTrue($this->verify($profile, self::BODY, ['x-hub-signature' => 'SHA256=' . hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)]));
		$this->assertFalse($this->verify($profile, self::BODY, ['x-hub-signature-256' => 'sha256=' . hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)]));
	}//end testAJiraStyleProfileVerifies()

	public function testATempoStyleProfileSignsBodyAndTimestamp(): void {
		$profile = $this->profile(
			[
				'credentialRef' => HmacBrokerFixture::SEVERAL,
				'header' => 'Tempo-Signature',
				'signedContent' => ['body', 'header:Tempo-Timestamp'],
				'timestampHeader' => 'Tempo-Timestamp',
				'toleranceSeconds' => 300,
				'secretSelector' => 'anyJsonValue',
			]
		);
		$stamp  = (string)(self::NOW - 60);
		$signed = [
			'tempo-timestamp' => $stamp,
			'tempo-signature' => hash_hmac('sha256', self::BODY . $stamp, HmacBrokerFixture::SEVERAL_SECRETS['second']),
		];

		$this->assertTrue($this->verify($profile, self::BODY, $signed));
		$this->assertFalse($this->verify($profile, self::BODY, ['tempo-signature' => $signed['tempo-signature']]));

		$stale  = (string)(self::NOW - 3600);
		$signed = ['tempo-timestamp' => $stale, 'tempo-signature' => hash_hmac('sha256', self::BODY . $stale, HmacBrokerFixture::SEVERAL_SECRETS['first'])];
		$this->assertFalse($this->verify($profile, self::BODY, $signed));
		$this->assertSecretNeverLogged();
	}//end testATempoStyleProfileSignsBodyAndTimestamp()

	public function testABase64ProfileWithMillisecondTimestampsAndASeparator(): void {
		$profile = $this->profile(
			[
				'header' => 'X-Signature',
				'encoding' => 'base64',
				'algorithm' => 'sha512',
				'signedContent' => ['header:X-Timestamp', 'body'],
				'separator' => '.',
				'timestampHeader' => 'X-Timestamp',
				'toleranceSeconds' => 300,
			]
		);
		$stamp   = (string)(self::NOW * 1000);
		$message = $stamp . '.' . self::BODY;
		$headers = ['x-timestamp' => $stamp, 'x-signature' => base64_encode(hash_hmac('sha512', $message, HmacBrokerFixture::SECRET, true))];

		$this->assertTrue($this->verify($profile, self::BODY, $headers));
	}//end testABase64ProfileWithMillisecondTimestampsAndASeparator()

	public function testAdmitsReadsTheTriggerConfigAndFailsClosed(): void {
		$signed   = ['x-sig' => hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)];
		$config   = ['verification' => ['credentialRef' => HmacBrokerFixture::PLAIN, 'header' => 'X-Sig']];
		$verifier = $this->verifier();

		$this->assertTrue($verifier->admits(config: $config, call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'alice')));
		$this->assertFalse($verifier->admits(config: $config, call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: '')));
		$this->assertFalse($verifier->admits(config: $config, call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'bob')));
		$this->assertFalse($verifier->admits(config: ['verification' => ['header' => 'X-Sig']], call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'alice')));
		$this->assertFalse($verifier->admits(config: [], call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'alice')));
	}//end testAdmitsReadsTheTriggerConfigAndFailsClosed()

	/**
	 * An alternative credential admits a call the profile's own credential cannot.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-the-app-credential-admits-a-delivery
	 */
	public function testAnAlternativeCredentialAdmitsTheCall(): void {
		$signed  = ['x-sig' => hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)];
		$call    = new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'alice');
		$alone   = ['verification' => ['credentialRef' => HmacBrokerFixture::OTHER_APP, 'header' => 'X-Sig']];
		$withApp = $alone;
		$withApp['verification']['alternatives'] = [['credentialRef' => HmacBrokerFixture::DOCUMENT, 'secretSelector' => 'jsonMember:webhookSecret', 'header' => 'X-Ignored']];

		$this->assertFalse($this->verifier()->admits(config: $alone, call: $call));
		$this->assertTrue($this->verifier()->admits(config: $withApp, call: $call));
		$this->assertFalse($this->verifier()->admits(config: $withApp, call: new WebhookCall(raw: self::BODY, headers: ['x-sig' => hash_hmac('sha256', self::BODY, 'guessed')], actingUserId: 'alice')));
		$this->assertSecretNeverLogged();
	}//end testAnAlternativeCredentialAdmitsTheCall()

	/**
	 * The profile's own credential still admits when alternatives are declared.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-the-plain-secret-still-admits-a-delivery
	 */
	public function testTheProfilesOwnCredentialStillAdmits(): void {
		$signed = ['x-sig' => hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)];
		$config = ['verification' => ['credentialRef' => HmacBrokerFixture::PLAIN, 'header' => 'X-Sig', 'alternatives' => [['credentialRef' => HmacBrokerFixture::OTHER_APP]]]];

		$this->assertTrue($this->verifier()->admits(config: $config, call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'alice')));
	}//end testTheProfilesOwnCredentialStillAdmits()

	/**
	 * Alternatives that are not a list of objects are refused at save time and fail closed.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#scenario-malformed-alternatives-are-refused
	 */
	public function testMalformedAlternativesAreRefused(): void {
		$signed = ['x-sig' => hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)];
		foreach ([['credentialRef' => 'x'], ['not-an-object'], 'text', [[]]] as $alternatives) {
			$config = ['verification' => ['credentialRef' => HmacBrokerFixture::PLAIN, 'header' => 'X-Sig', 'alternatives' => $alternatives]];
			$this->assertFalse($this->verifier()->admits(config: $config, call: new WebhookCall(raw: self::BODY, headers: $signed, actingUserId: 'alice')));
			try {
				WebhookVerificationProfile::allFromConfig(config: $config);
				$this->fail('Malformed alternatives were accepted.');
			} catch (\InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
	}//end testMalformedAlternativesAreRefused()

	public function testTheBrokerIsAskedAsTheFlowsOwningApp(): void {
		$this->assertSame('integriq', $this->askedApp(appId: 'integriq'));
		$this->assertSame('integriq', $this->askedApp(appId: '  integriq '));
	}//end testTheBrokerIsAskedAsTheFlowsOwningApp()

	public function testAFlowWithoutAnOwningAppIsCheckedAsOpenRegister(): void {
		$this->assertSame(WebhookProfileVerifier::APP_ID, $this->askedApp(appId: ''));
		$this->assertSame(WebhookProfileVerifier::APP_ID, $this->askedApp(appId: '   '));
		$this->assertSame(WebhookProfileVerifier::APP_ID, $this->askedApp(appId: null));
	}//end testAFlowWithoutAnOwningAppIsCheckedAsOpenRegister()

	public function testTheProfileIsReadFromAJsonString(): void {
		$profile = WebhookVerificationProfile::fromConfig(
			config: ['verification' => (string)json_encode(['credentialRef' => HmacBrokerFixture::PLAIN, 'header' => 'X-Sig'])]
		);

		$this->assertSame(HmacBrokerFixture::PLAIN, $profile->credentialRef);
		$this->assertSame('sha256', $profile->rule->scheme->algorithm);
		$this->assertSame('hex', $profile->rule->scheme->encoding);
		$this->assertSame(['body'], $profile->signedContent);
	}//end testTheProfileIsReadFromAJsonString()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function malformedProfiles(): array {
		$base = ['credentialRef' => 'c', 'header' => 'X-Sig'];

		return [
			'no profile' => [[]],
			'a list' => [['verification' => ['a', 'b']]],
			'no credential' => [['verification' => ['header' => 'X-Sig']]],
			'no header' => [['verification' => ['credentialRef' => 'c']]],
			'unknown algorithm' => [['verification' => $base + ['algorithm' => 'md5']]],
			'unknown encoding' => [['verification' => $base + ['encoding' => 'base32']]],
			'unknown selector' => [['verification' => $base + ['secretSelector' => 'first']]],
			'bad part' => [['verification' => $base + ['signedContent' => ['query:x']]]],
			'empty parts' => [['verification' => $base + ['signedContent' => []]]],
			'negative tolerance' => [['verification' => $base + ['toleranceSeconds' => -1]]],
		];
	}//end malformedProfiles()

	/**
	 * @param array<string, mixed> $config The trigger config.
	 */
	#[DataProvider('malformedProfiles')]
	public function testAMalformedProfileIsRefused(array $config): void {
		$this->expectException(InvalidArgumentException::class);
		WebhookVerificationProfile::fromConfig(config: $config);
	}//end testAMalformedProfileIsRefused()

	/**
	 * A profile over PLAIN with the given members.
	 *
	 * @param array<string, mixed> $members The profile members.
	 *
	 * @return WebhookVerificationProfile
	 */
	private function profile(array $members): WebhookVerificationProfile {
		return WebhookVerificationProfile::fromConfig(config: ['verification' => $members + ['credentialRef' => HmacBrokerFixture::PLAIN]]);
	}//end profile()

	/**
	 * Verify a call as alice, at NOW.
	 *
	 * @param WebhookVerificationProfile $profile The profile.
	 * @param string                     $raw     The raw body.
	 * @param array<string, string>      $headers The headers, lower-cased.
	 *
	 * @return bool
	 */
	private function verify(WebhookVerificationProfile $profile, string $raw, array $headers): bool {
		return $this->verifier()->verify(profile: $profile, call: new WebhookCall(raw: $raw, headers: $headers, actingUserId: 'alice'));
	}//end verify()

	/**
	 * The app id a signed call made with this owning app reaches the broker with.
	 *
	 * @param string|null $appId The call's owning app, or null to leave it out.
	 *
	 * @return string
	 */
	private function askedApp(?string $appId): string {
		$asked  = [];
		$broker = $this->createMock(CredentialBrokerHmacInterface::class);
		$broker->expects($this->once())->method('verifyHmac')->willReturnCallback(
			static function (HmacCheck $check) use (&$asked): bool {
				$asked[] = $check->appId;
				return true;
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$headers = ['x-sig' => hash_hmac('sha256', self::BODY, HmacBrokerFixture::SECRET)];
		$call    = match ($appId) {
			null => new WebhookCall(raw: self::BODY, headers: $headers, actingUserId: 'alice'),
			default => new WebhookCall(raw: self::BODY, headers: $headers, actingUserId: 'alice', appId: $appId),
		};

		$verified = (new WebhookProfileVerifier(broker: $broker, time: $time))->verify(profile: $this->profile(['header' => 'X-Sig']), call: $call);

		$this->assertTrue($verified);

		return $asked[0];
	}//end askedApp()

	/**
	 * The verifier over the fixture's real broker and HMAC verifier, at NOW.
	 *
	 * @return WebhookProfileVerifier
	 */
	private function verifier(): WebhookProfileVerifier {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		return new WebhookProfileVerifier(broker: $this->fixture->verifier(test: $this), time: $time);
	}//end verifier()

	/**
	 * The secret appears in no log line.
	 *
	 * @return void
	 */
	private function assertSecretNeverLogged(): void {
		foreach ($this->fixture->logged as $line) {
			$this->assertStringNotContainsString(HmacBrokerFixture::SECRET, $line);
			foreach (HmacBrokerFixture::SEVERAL_SECRETS as $secret) {
				$this->assertStringNotContainsString($secret, $line);
			}
		}
	}//end assertSecretNeverLogged()
}//end class
