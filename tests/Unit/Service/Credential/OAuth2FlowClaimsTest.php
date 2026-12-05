<?php

/**
 * OAuth2FlowClaimsTest — reading the claims a connect flow carries through its state.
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
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OAuth2FlowClaims.
 */
class OAuth2FlowClaimsTest extends TestCase {

	/**
	 * String and trimmed reads fall back to the default and cast.
	 *
	 * @return void
	 */
	public function testStringAndTrimmed(): void {
		$claims = new OAuth2FlowClaims(claims: ['p' => ' mastodon ', 'n' => 7]);
		self::assertSame(expected: ' mastodon ', actual: $claims->string(key: 'p'));
		self::assertSame(expected: 'mastodon', actual: $claims->trimmed(key: 'p'));
		self::assertSame(expected: '7', actual: $claims->string(key: 'n'));
		self::assertSame(expected: 'fallback', actual: $claims->string(key: 'missing', default: 'fallback'));
		self::assertSame(expected: '', actual: $claims->trimmed(key: 'missing'));
	}//end testStringAndTrimmed()

	/**
	 * The organisation claim is passed through, null when absent.
	 *
	 * @return void
	 */
	public function testOrganisation(): void {
		self::assertSame(expected: 'org-1', actual: (new OAuth2FlowClaims(claims: ['o' => 'org-1']))->organisation());
		self::assertNull((new OAuth2FlowClaims(claims: []))->organisation());
	}//end testOrganisation()

	/**
	 * A pinned host is normalised to its origin; a blank one is no pin.
	 *
	 * @return void
	 */
	public function testPinnedHost(): void {
		self::assertSame(expected: 'https://mastodon.example', actual: (new OAuth2FlowClaims(claims: ['h' => ' https://Mastodon.Example/ ']))->pinnedHost());
		self::assertNull((new OAuth2FlowClaims(claims: ['h' => '   ']))->pinnedHost());
		self::assertNull((new OAuth2FlowClaims(claims: []))->pinnedHost());
	}//end testPinnedHost()

	/**
	 * A pinned host that is not a public https origin is refused, not silently dropped.
	 *
	 * @return void
	 */
	public function testPinnedHostRefusesLoopback(): void {
		$this->expectException(InvalidArgumentException::class);
		(new OAuth2FlowClaims(claims: ['h' => 'https://localhost']))->pinnedHost();
	}//end testPinnedHostRefusesLoopback()

	/**
	 * Requested scopes win; empty or malformed ones fall back to the provider defaults, as strings.
	 *
	 * @return void
	 */
	public function testScopes(): void {
		$provider = ['oauth2' => ['defaultScopes' => ['read', 'write']]];
		self::assertSame(expected: ['profile'], actual: (new OAuth2FlowClaims(claims: ['sc' => ['x' => 'profile']]))->scopes(provider: $provider));
		self::assertSame(expected: ['read', 'write'], actual: (new OAuth2FlowClaims(claims: ['sc' => []]))->scopes(provider: $provider));
		self::assertSame(expected: ['read', 'write'], actual: (new OAuth2FlowClaims(claims: ['sc' => 'profile']))->scopes(provider: $provider));
		self::assertSame(expected: ['1'], actual: (new OAuth2FlowClaims(claims: ['sc' => [1]]))->scopes(provider: $provider));
	}//end testScopes()

	/**
	 * Without requested scopes and without usable defaults the scope list is empty.
	 *
	 * @return void
	 */
	public function testScopesWithoutDefaults(): void {
		self::assertSame(expected: [], actual: (new OAuth2FlowClaims(claims: []))->scopes(provider: []));
		self::assertSame(expected: [], actual: (new OAuth2FlowClaims(claims: []))->scopes(provider: ['oauth2' => ['defaultScopes' => 'read']]));
	}//end testScopesWithoutDefaults()

	/**
	 * openregister is always among the allowed apps, once, and a malformed claim reads as only openregister.
	 *
	 * @return void
	 */
	public function testAllowedAppsAlwaysIncludeOpenRegister(): void {
		self::assertSame(expected: ['openregister'], actual: (new OAuth2FlowClaims(claims: []))->allowedApps());
		self::assertSame(expected: ['openregister'], actual: (new OAuth2FlowClaims(claims: ['a' => 'pipelinq']))->allowedApps());
		self::assertSame(expected: ['pipelinq', 'openregister'], actual: (new OAuth2FlowClaims(claims: ['a' => ['k' => 'pipelinq']]))->allowedApps());
		self::assertSame(expected: ['openregister', 'pipelinq'], actual: (new OAuth2FlowClaims(claims: ['a' => ['openregister', 'pipelinq']]))->allowedApps());
	}//end testAllowedAppsAlwaysIncludeOpenRegister()
}//end class
