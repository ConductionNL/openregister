<?php

/**
 * OAuth2AuthorizationUrls — builds the URL a person is sent to to authorise a connection.
 *
 * Split out of {@see OAuth2ConnectService}: the request parameters, the PKCE challenge and the
 * provider's own extra parameters, assembled into one absolute URL. The OAuth2 client is
 * resolved HERE rather than by the caller, so a controller never handles a client secret it
 * has no use for.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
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

namespace OCA\OpenRegister\Service\Credential;

use InvalidArgumentException;

/**
 * Builds the authorization URL for a provider and a flow.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */
class OAuth2AuthorizationUrls {
	/**
	 * Resolves the client id for the authorization request.
	 *
	 * @var OAuth2ClientResolver
	 */
	private readonly OAuth2ClientResolver $clients;

	/**
	 * Constructor.
	 *
	 * @param OAuth2ClientResolver $clients Resolves the client id and secret for a provider.
	 *
	 * @return void
	 */
	public function __construct(OAuth2ClientResolver $clients) {
		$this->clients = $clients;
	}//end __construct()

	/**
	 * Build the authorization URL a person is sent to.
	 *
	 * @param array<string, mixed>       $provider The catalogue provider entry.
	 * @param array<string, mixed>       $claims   The flow's claims (provider, scopes, host, client).
	 * @param OAuth2AuthorizationRequest $request  The callback, signed state and PKCE challenge.
	 *
	 * @return string The absolute authorization URL.
	 *
	 * @throws InvalidArgumentException When the entry names no usable authorization endpoint.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	public function build(array $provider, array $claims, OAuth2AuthorizationRequest $request): string {
		$flow = new OAuth2FlowClaims(claims: $claims);
		$config = new OAuth2ProviderConfig(provider: $provider);
		$instanceBaseUrl = $flow->pinnedHost();
		$query = array_merge(
			$this->authorizationQuery(flow: $flow, request: $request),
			['scope' => implode($config->scopeSeparator(), $flow->scopes(provider: $provider))],
			$this->pkceChallenge(config: $config, challenge: $request->challenge),
			$config->authorizationParameters()
		);

		return $config->endpoint(key: 'authorizationEndpoint', instanceBaseUrl: $instanceBaseUrl) . '?' . http_build_query($query);
	}//end build()

	/**
	 * The core authorization request parameters, with the client resolved for them.
	 *
	 * @param OAuth2FlowClaims           $flow    The flow's claims.
	 * @param OAuth2AuthorizationRequest $request The callback and signed state.
	 *
	 * @return array<string, string> The query parameters.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	private function authorizationQuery(OAuth2FlowClaims $flow, OAuth2AuthorizationRequest $request): array {
		$client = $this->clients->resolve(
			credential: ['clientId' => $flow->string(key: 'cl'), 'clientCredentialRef' => $flow->string(key: 'cr')],
			provider: $flow->string(key: 'p'),
			actingUserId: $flow->string(key: 'u')
		);

		return [
			'response_type' => 'code',
			'client_id' => $client['clientId'],
			'redirect_uri' => $request->redirectUri,
			'state' => $request->state,
		];
	}//end authorizationQuery()

	/**
	 * The PKCE challenge parameters, for a provider that requires them.
	 *
	 * @param OAuth2ProviderConfig $config    The provider's oauth2 block.
	 * @param string               $challenge The PKCE code challenge.
	 *
	 * @return array<string, string> The challenge parameters, or an empty array.
	 *
	 * @spec exclude private request builder with no behaviour of its own
	 */
	private function pkceChallenge(OAuth2ProviderConfig $config, string $challenge): array {
		if ($config->usesPkce() === false) {
			return [];
		}

		return ['code_challenge' => $challenge, 'code_challenge_method' => 'S256'];
	}//end pkceChallenge()
}//end class
