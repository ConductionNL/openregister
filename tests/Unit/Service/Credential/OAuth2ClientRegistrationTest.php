<?php

/**
 * Unit tests for OAuth2ClientRegistration: the scopes a flow asked for, or the provider's defaults.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\OAuth2ClientRegistration;
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use PHPUnit\Framework\TestCase;

/**
 * A provider entry, the flow's claims and the redirect uri, read together.
 */
final class OAuth2ClientRegistrationTest extends TestCase {

	/**
	 * A registration over the given provider entry and claims.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 * @param array<string, mixed> $claims   The flow claims.
	 *
	 * @return OAuth2ClientRegistration
	 */
	private function registration(array $provider, array $claims): OAuth2ClientRegistration {
		return new OAuth2ClientRegistration(provider: $provider, claims: $claims, redirectUri: 'https://nc.example/callback');
	}//end registration()

	/**
	 * The flow reads the registration's own claims.
	 *
	 * @return void
	 */
	public function testFlowIsBuiltOverTheClaims(): void {
		$this->assertInstanceOf(OAuth2FlowClaims::class, $this->registration(provider: [], claims: ['sc' => ['a']])->flow());
	}//end testFlowIsBuiltOverTheClaims()

	/**
	 * Scopes the flow asked for win over the provider's defaults, and are returned as strings.
	 *
	 * @return void
	 */
	public function testRequestedScopesWin(): void {
		$registration = $this->registration(
			provider: ['oauth2' => ['defaultScopes' => ['default']]],
			claims: ['sc' => ['mail.read', 5]]
		);

		$this->assertSame(['mail.read', '5'], $registration->scopes());
	}//end testRequestedScopesWin()

	/**
	 * With no or empty requested scopes the provider's declared defaults are used.
	 *
	 * @return void
	 */
	public function testProviderDefaultsApplyWhenNoneWereRequested(): void {
		$provider = ['oauth2' => ['defaultScopes' => ['openid', 'profile']]];

		$this->assertSame(['openid', 'profile'], $this->registration(provider: $provider, claims: [])->scopes());
		$this->assertSame(['openid', 'profile'], $this->registration(provider: $provider, claims: ['sc' => []])->scopes());
		$this->assertSame(['openid', 'profile'], $this->registration(provider: $provider, claims: ['sc' => 'not-a-list'])->scopes());
	}//end testProviderDefaultsApplyWhenNoneWereRequested()

	/**
	 * With nothing requested and no usable default, there are no scopes.
	 *
	 * @return void
	 */
	public function testNoScopesWhenThereAreNoDefaults(): void {
		$this->assertSame([], $this->registration(provider: [], claims: [])->scopes());
		$this->assertSame([], $this->registration(provider: ['oauth2' => ['defaultScopes' => 'openid']], claims: [])->scopes());
	}//end testNoScopesWhenThereAreNoDefaults()
}//end class
