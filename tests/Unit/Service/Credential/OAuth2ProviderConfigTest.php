<?php

/**
 * OAuth2ProviderConfigTest — reading the oauth2 block of a catalogue provider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\OAuth2ProviderConfig;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OAuth2ProviderConfig.
 */
class OAuth2ProviderConfigTest extends TestCase {

	/**
	 * A provider without an oauth2 block, or with a non-array one, reads as the defaults.
	 *
	 * @return void
	 */
	public function testMissingOrMalformedBlockReadsAsDefaults(): void {
		foreach ([[], ['oauth2' => 'nope'], ['oauth2' => null]] as $provider) {
			$config = new OAuth2ProviderConfig(provider: $provider);
			self::assertFalse($config->usesPkce());
			self::assertFalse($config->usesBasicClientAuth());
			self::assertSame(expected: ' ', actual: $config->scopeSeparator());
			self::assertSame(expected: [], actual: $config->authorizationParameters());
			self::assertFalse($config->declares(key: 'tokenUrl'));
		}
	}//end testMissingOrMalformedBlockReadsAsDefaults()

	/**
	 * PKCE is on only for S256; plain or anything else is off.
	 *
	 * @return void
	 */
	public function testPkceOnlyForS256(): void {
		self::assertTrue((new OAuth2ProviderConfig(provider: ['oauth2' => ['pkce' => 'S256']]))->usesPkce());
		self::assertFalse((new OAuth2ProviderConfig(provider: ['oauth2' => ['pkce' => 'plain']]))->usesPkce());
		self::assertFalse((new OAuth2ProviderConfig(provider: ['oauth2' => ['pkce' => 's256']]))->usesPkce());
	}//end testPkceOnlyForS256()

	/**
	 * Basic client auth is on only for client_secret_basic.
	 *
	 * @return void
	 */
	public function testBasicClientAuthOnlyForClientSecretBasic(): void {
		self::assertTrue((new OAuth2ProviderConfig(provider: ['oauth2' => ['clientAuth' => 'client_secret_basic']]))->usesBasicClientAuth());
		self::assertFalse((new OAuth2ProviderConfig(provider: ['oauth2' => ['clientAuth' => 'client_secret_post']]))->usesBasicClientAuth());
	}//end testBasicClientAuthOnlyForClientSecretBasic()

	/**
	 * The scope separator and authorisation parameters come from the block; a non-array parameter set reads as empty.
	 *
	 * @return void
	 */
	public function testSeparatorAndAuthorizationParameters(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['scopeSeparator' => ',', 'authorizationParameters' => ['prompt' => 'consent']]]);
		self::assertSame(expected: ',', actual: $config->scopeSeparator());
		self::assertSame(expected: ['prompt' => 'consent'], actual: $config->authorizationParameters());

		$bad = new OAuth2ProviderConfig(provider: ['oauth2' => ['authorizationParameters' => 'prompt=consent']]);
		self::assertSame(expected: [], actual: $bad->authorizationParameters());
	}//end testSeparatorAndAuthorizationParameters()

	/**
	 * A key declared as null counts as not declared.
	 *
	 * @return void
	 */
	public function testDeclaresTreatsNullAsAbsent(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['revokeUrl' => null, 'tokenUrl' => '']]);
		self::assertFalse($config->declares(key: 'revokeUrl'));
		self::assertTrue($config->declares(key: 'tokenUrl'));
	}//end testDeclaresTreatsNullAsAbsent()

	/**
	 * An absolute endpoint is returned trimmed and ignores the instance URL.
	 *
	 * @return void
	 */
	public function testAbsoluteEndpointIgnoresInstance(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['tokenUrl' => ' https://auth.example/token ']]);
		self::assertSame(expected: 'https://auth.example/token', actual: $config->endpoint(key: 'tokenUrl', instanceBaseUrl: 'https://mastodon.example'));
		self::assertSame(expected: 'https://auth.example/token', actual: $config->endpoint(key: 'tokenUrl', instanceBaseUrl: null));
	}//end testAbsoluteEndpointIgnoresInstance()

	/**
	 * A relative endpoint is joined to the normalised instance origin with exactly one slash.
	 *
	 * @return void
	 */
	public function testRelativeEndpointJoinsInstanceOrigin(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['tokenUrl' => '/oauth/token', 'endpointsRelativeToInstance' => true]]);
		self::assertSame(expected: 'https://mastodon.example/oauth/token', actual: $config->endpoint(key: 'tokenUrl', instanceBaseUrl: 'https://Mastodon.Example/'));

		$bare = new OAuth2ProviderConfig(provider: ['oauth2' => ['authorizeUrl' => 'oauth/authorize', 'endpointsRelativeToInstance' => true]]);
		self::assertSame(expected: 'https://mastodon.example/oauth/authorize', actual: $bare->endpoint(key: 'authorizeUrl', instanceBaseUrl: 'https://mastodon.example'));
	}//end testRelativeEndpointJoinsInstanceOrigin()

	/**
	 * Only the boolean true makes endpoints relative; a truthy string does not.
	 *
	 * @return void
	 */
	public function testRelativeFlagMustBeBooleanTrue(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['tokenUrl' => '/oauth/token', 'endpointsRelativeToInstance' => 'true']]);
		self::assertSame(expected: '/oauth/token', actual: $config->endpoint(key: 'tokenUrl', instanceBaseUrl: 'https://mastodon.example'));
	}//end testRelativeFlagMustBeBooleanTrue()

	/**
	 * A relative endpoint refuses an instance URL that is not a public https origin.
	 *
	 * @return void
	 */
	public function testRelativeEndpointRefusesUnsafeInstance(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['tokenUrl' => '/oauth/token', 'endpointsRelativeToInstance' => true]]);
		$this->expectException(InvalidArgumentException::class);
		$config->endpoint(key: 'tokenUrl', instanceBaseUrl: 'http://localhost');
	}//end testRelativeEndpointRefusesUnsafeInstance()

	/**
	 * A missing or blank endpoint is refused with the key in the message.
	 *
	 * @return void
	 */
	public function testBlankEndpointRefused(): void {
		$config = new OAuth2ProviderConfig(provider: ['oauth2' => ['tokenUrl' => '   ']]);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('the catalogue names no tokenUrl for this provider');
		$config->endpoint(key: 'tokenUrl', instanceBaseUrl: null);
	}//end testBlankEndpointRefused()
}//end class
