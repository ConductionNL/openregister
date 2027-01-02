<?php

/**
 * Direct tests for WebhookVerificationProfile: reading a profile from trigger config, building
 * the signed message, the freshness window and the claimed signature.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\WebhookVerificationProfile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\WebhookVerificationProfile::class)]
class WebhookVerificationProfileTest extends TestCase {

	private const NOW = 1767225600;

	public function testDefaultsApplyToAMinimalProfile(): void {
		$profile = WebhookVerificationProfile::fromConfig(config: self::config());

		$this->assertSame('cred-1', $profile->credentialRef);
		$this->assertSame('sha256', $profile->rule->scheme->algorithm);
		$this->assertSame('hex', $profile->rule->scheme->encoding);
		$this->assertSame('plain', $profile->rule->scheme->secretSelector);
		$this->assertSame('X-Signature', $profile->rule->header);
		$this->assertSame('', $profile->rule->prefix);
		$this->assertSame(['body'], $profile->signedContent);
		$this->assertSame(['separator' => '', 'timestampHeader' => '', 'toleranceSeconds' => 0], $profile->window);
	}//end testDefaultsApplyToAMinimalProfile()

	public function testChoicesAreTrimmedAndLowerCased(): void {
		$profile = WebhookVerificationProfile::fromConfig(
			config: self::config(['algorithm' => ' SHA512 ', 'encoding' => 'Base64', 'credentialRef' => '  cred-2 ', 'secretSelector' => 'jsonMember:token'])
		);

		$this->assertSame('cred-2', $profile->credentialRef);
		$this->assertSame('sha512', $profile->rule->scheme->algorithm);
		$this->assertSame('base64', $profile->rule->scheme->encoding);
		$this->assertSame('jsonMember:token', $profile->rule->scheme->secretSelector);
	}//end testChoicesAreTrimmedAndLowerCased()

	public function testAProfileIsReadFromAJsonString(): void {
		$config  = ['verification' => (string)json_encode(['credentialRef' => 'cred-1', 'header' => 'X-Sig'])];
		$profile = WebhookVerificationProfile::fromConfig(config: $config);

		$this->assertSame('X-Sig', $profile->rule->header);
	}//end testAProfileIsReadFromAJsonString()

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function invalidConfigs(): array {
		$base = ['credentialRef' => 'cred-1', 'header' => 'X-Signature'];

		return [
			'no profile' => [[]],
			'profile is a list' => [['verification' => ['a', 'b']]],
			'missing credential' => [['verification' => ['header' => 'X-Signature']]],
			'blank header' => [['verification' => ['credentialRef' => 'cred-1', 'header' => '  ']]],
			'header not text' => [['verification' => ['credentialRef' => 'cred-1', 'header' => 7]]],
			'unknown algorithm' => [['verification' => $base + ['algorithm' => 'md5']]],
			'unknown encoding' => [['verification' => $base + ['encoding' => 'binary']]],
			'unknown selector' => [['verification' => $base + ['secretSelector' => 'jsonMember: ']]],
			'empty signed content' => [['verification' => $base + ['signedContent' => []]]],
			'signed content not a list' => [['verification' => $base + ['signedContent' => 'body']]],
			'unknown part' => [['verification' => $base + ['signedContent' => ['query']]]],
			'header part without name' => [['verification' => $base + ['signedContent' => ['header: ']]]],
			'negative tolerance' => [['verification' => $base + ['toleranceSeconds' => -1]]],
			'tolerance not whole' => [['verification' => $base + ['toleranceSeconds' => '30']]],
		];
	}//end invalidConfigs()

	/**
	 * @param array<string,mixed> $config The trigger config.
	 *
	 * @return void
	 */
	#[DataProvider('invalidConfigs')]
	public function testAnInvalidProfileIsRefused(array $config): void {
		$this->expectException(InvalidArgumentException::class);
		WebhookVerificationProfile::fromConfig(config: $config);
	}//end testAnInvalidProfileIsRefused()

	public function testAlternativesOverrideOnlyCredentialAndSelector(): void {
		$profiles = WebhookVerificationProfile::allFromConfig(
			config: self::config([
				'algorithm' => 'sha1',
				'alternatives' => [
					['credentialRef' => 'cred-old', 'secretSelector' => 'anyJsonValue', 'header' => 'X-Other', 'algorithm' => 'sha512'],
				],
			])
		);

		$this->assertCount(2, $profiles);
		$this->assertSame('cred-1', $profiles[0]->credentialRef);
		$this->assertSame('cred-old', $profiles[1]->credentialRef);
		$this->assertSame('anyJsonValue', $profiles[1]->rule->scheme->secretSelector);
		$this->assertSame('X-Signature', $profiles[1]->rule->header);
		$this->assertSame('sha1', $profiles[1]->rule->scheme->algorithm);
	}//end testAlternativesOverrideOnlyCredentialAndSelector()

	public function testWithoutAlternativesThereIsOneProfile(): void {
		$this->assertCount(1, WebhookVerificationProfile::allFromConfig(config: self::config()));
	}//end testWithoutAlternativesThereIsOneProfile()

	public function testBadAlternativesAreRefused(): void {
		$cases = [['alternatives' => ['a' => []]], ['alternatives' => 'cred-2'], ['alternatives' => [['cred-2']]], ['alternatives' => ['cred-2']]];
		foreach ($cases as $case) {
			try {
				WebhookVerificationProfile::allFromConfig(config: self::config($case));
				$this->fail('Refusal expected for ' . json_encode($case));
			} catch (InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
	}//end testBadAlternativesAreRefused()

	public function testTheMessageJoinsBodyAndHeadersInOrder(): void {
		$profile = WebhookVerificationProfile::fromConfig(
			config: self::config(['signedContent' => ['header:X-Timestamp', 'body'], 'separator' => '.'])
		);

		$this->assertSame('1700.{"a":1}', $profile->messageOf(raw: '{"a":1}', headers: ['x-timestamp' => ' 1700 ']));
		$this->assertNull($profile->messageOf(raw: '{"a":1}', headers: []));
		$this->assertSame('raw', WebhookVerificationProfile::fromConfig(config: self::config())->messageOf(raw: 'raw', headers: []));
	}//end testTheMessageJoinsBodyAndHeadersInOrder()

	public function testFreshnessIsAlwaysTrueWithoutAWindow(): void {
		$this->assertTrue(WebhookVerificationProfile::fromConfig(config: self::config())->isFresh(headers: [], now: self::NOW));
		$this->assertTrue(
			WebhookVerificationProfile::fromConfig(config: self::config(['timestampHeader' => 'X-Ts']))->isFresh(headers: [], now: self::NOW)
		);
	}//end testFreshnessIsAlwaysTrueWithoutAWindow()

	public function testFreshnessReadsSecondsMillisecondsAndDates(): void {
		$profile = WebhookVerificationProfile::fromConfig(config: self::config(['timestampHeader' => 'X-Ts', 'toleranceSeconds' => 300]));

		$this->assertTrue($profile->isFresh(headers: ['x-ts' => (string)(self::NOW - 300)], now: self::NOW));
		$this->assertFalse($profile->isFresh(headers: ['x-ts' => (string)(self::NOW - 301)], now: self::NOW));
		$this->assertTrue($profile->isFresh(headers: ['x-ts' => (string)((self::NOW + 100) * 1000)], now: self::NOW));
		$this->assertFalse($profile->isFresh(headers: ['x-ts' => (string)((self::NOW + 400) * 1000)], now: self::NOW));
		$this->assertTrue($profile->isFresh(headers: ['x-ts' => gmdate('D, d M Y H:i:s', self::NOW - 60) . ' GMT'], now: self::NOW));
		$this->assertFalse($profile->isFresh(headers: ['x-ts' => 'not a date'], now: self::NOW));
		$this->assertFalse($profile->isFresh(headers: [], now: self::NOW));
	}//end testFreshnessReadsSecondsMillisecondsAndDates()

	public function testTheGivenSignatureDropsItsPrefixCaseInsensitively(): void {
		$prefixed = WebhookVerificationProfile::fromConfig(config: self::config(['prefix' => 'sha256=']));

		$this->assertSame('abc', $prefixed->givenOf(headers: ['x-signature' => 'SHA256=abc']));
		$this->assertSame('', $prefixed->givenOf(headers: ['x-signature' => 'sha1=abc']));
		$this->assertSame('', $prefixed->givenOf(headers: []));
		$this->assertSame('abc', WebhookVerificationProfile::fromConfig(config: self::config())->givenOf(headers: ['x-signature' => ' abc ']));
	}//end testTheGivenSignatureDropsItsPrefixCaseInsensitively()

	/**
	 * A trigger config with a minimal verification profile plus the given fields.
	 *
	 * @param array<string,mixed> $extra Fields to add to or replace in the profile.
	 *
	 * @return array<string,mixed>
	 */
	private static function config(array $extra = []): array {
		return ['verification' => array_replace(['credentialRef' => 'cred-1', 'header' => 'X-Signature'], $extra)];
	}//end config()
}//end class
