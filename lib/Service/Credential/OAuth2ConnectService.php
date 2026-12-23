<?php

/**
 * OAuth2ConnectService — builds an authorization URL and redeems the code it returns.
 *
 * The half of the connect flow that talks to a provider. The controller owns the
 * HTTP shape and the authorization decisions; this owns what a provider is asked
 * for, what comes back, and how the answer becomes a credential.
 *
 * A FAILED EXCHANGE LEAVES NOTHING BEHIND. Nothing is written until the token
 * response is in hand, so a provider refusal produces no half-made connection for
 * somebody to find later and wonder about. The re-authorisation refusals run
 * before the exchange, so a repair that would re-point a credential costs the
 * provider nothing either.
 *
 * The jobs behind this seam live BESIDE it, and are reached through here so a
 * caller has one connect seam rather than several:
 * {@see OAuth2InstanceClient} registers the OAuth2 application that a provider with
 * no central registry has no other way to get, {@see OAuth2CodeExchange} redeems the
 * code, {@see OAuth2ConnectionWriter} repairs in place or mints (and owns the rule
 * that a re-authorisation may not re-point a credential), and
 * {@see OAuth2UpstreamRevoker} revokes at the provider on disconnect. Each is a
 * whole step with its own failure posture.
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
 * Builds authorization URLs and turns authorization codes into credentials.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */
class OAuth2ConnectService implements OAuth2ConnectServiceInterface {
	/**
	 * The credential kind this service mints.
	 *
	 * @var string
	 */
	public const KIND = 'oauth2-token-set';

	/**
	 * Declares every provider's endpoints and grants.
	 *
	 * @var ProviderCatalogue
	 */
	private readonly ProviderCatalogue $catalogue;

	/**
	 * Registers or reuses a per-instance OAuth2 application.
	 *
	 * @var OAuth2InstanceClient
	 */
	private readonly OAuth2InstanceClient $instanceClients;

	/**
	 * Builds the authorization URL.
	 *
	 * @var OAuth2AuthorizationUrls
	 */
	private readonly OAuth2AuthorizationUrls $urls;

	/**
	 * Redeems a verified flow's code and stores the token set.
	 *
	 * @var OAuth2ConnectCompletion
	 */
	private readonly OAuth2ConnectCompletion $completion;

	/**
	 * Revokes a connection at the provider, best effort.
	 *
	 * @var OAuth2UpstreamRevoker
	 */
	private readonly OAuth2UpstreamRevoker $revoker;

	/**
	 * Constructor.
	 *
	 * @param OAuth2ConnectClients $sources The provider catalogue, client resolver and per-instance client registration.
	 * @param OAuth2ConnectSteps   $steps   The code exchange, connection writer and upstream revoker.
	 *
	 * @return void
	 */
	public function __construct(
		OAuth2ConnectClients $sources,
		OAuth2ConnectSteps $steps,
	) {
		$this->catalogue = $sources->catalogue;
		$this->urls = new OAuth2AuthorizationUrls(clients: $sources->clients);
		$this->instanceClients = $sources->instanceClients;
		$this->completion = new OAuth2ConnectCompletion(clients: $sources->clients, exchange: $steps->exchange, writer: $steps->writer);
		$this->revoker = $steps->revoker;
	}//end __construct()

	/**
	 * Make sure a per-instance provider has a client before the person is sent onward.
	 *
	 * Delegated to {@see OAuth2InstanceClient}, which owns the register-at-most-once
	 * rule; it stays on this service's surface so the controller talks to one connect
	 * seam rather than to every collaborator behind it.
	 *
	 * @param OAuth2ClientRegistration $registration The catalogue provider entry, the claims assembled so far and the
	 *                                               callback to register.
	 *
	 * @return array<string, mixed> The claims, carrying a client id and its credentialRef, and
	 *                              OAuth2InstanceClient::MINTED_KEY when a new client was registered.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-bluesky-is-its-own-client-and-mastodon-registers-per-instance
	 */
	#[\Override]
	public function ensureInstanceClient(OAuth2ClientRegistration $registration): array {
		return $this->instanceClients->ensure(registration: $registration);
	}//end ensureInstanceClient()

	/**
	 * Resolve a provider entry, refusing anything that is not an OAuth2 token set.
	 *
	 * @param string $providerId The catalogue provider identifier.
	 *
	 * @return array<string, mixed> The provider entry.
	 *
	 * @throws InvalidArgumentException When the provider is unknown or is not an OAuth2 token set.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	#[\Override]
	public function oauth2Provider(string $providerId): array {
		$provider = $this->catalogue->get($providerId);
		if ($provider === null || (string)($provider['kind'] ?? '') !== self::KIND) {
			throw new InvalidArgumentException(message: 'provider "' . $providerId . '" is not an OAuth2 connection');
		}

		if (is_array(($provider['oauth2'] ?? null)) === false) {
			throw new InvalidArgumentException(message: 'provider "' . $providerId . '" declares no oauth2 block');
		}

		return $provider;
	}//end oauth2Provider()

	/**
	 * The per-request values an authorization URL is built from.
	 *
	 * @param string                             $redirectUri The callback the provider must redirect to.
	 * @param array{state: string, challenge: string} $issued      The signed state and its PKCE challenge, as the
	 *                                                         flow state service issued them.
	 *
	 * @return OAuth2AuthorizationRequest The request, to hand to {@see authorizationUrl()}.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	#[\Override]
	public function authorizationRequest(string $redirectUri, array $issued): OAuth2AuthorizationRequest {
		return new OAuth2AuthorizationRequest(redirectUri: $redirectUri, state: $issued['state'], challenge: $issued['challenge']);
	}//end authorizationRequest()

	/**
	 * Build the authorization URL a person is sent to.
	 *
	 * The OAuth2 client is resolved HERE rather than by the caller, so a controller
	 * never handles a client secret it has no use for.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 * @param array<string, mixed> $claims The flow's claims (provider, scopes, host, client).
	 * @param OAuth2AuthorizationRequest $request The callback, signed state and PKCE challenge, from {@see authorizationRequest()}.
	 *
	 * @return string The absolute authorization URL.
	 *
	 * @throws InvalidArgumentException When the entry names no usable authorization endpoint.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
	 */
	#[\Override]
	public function authorizationUrl(array $provider, array $claims, OAuth2AuthorizationRequest $request): string {
		return $this->urls->build(provider: $provider, claims: $claims, request: $request);
	}//end authorizationUrl()

	/**
	 * Exchange an authorization code and mint or overwrite the credential.
	 *
	 * @param array<string, mixed> $claims The verified state claims.
	 * @param OAuth2CodeGrant      $grant  The authorization code the provider returned, the PKCE code verifier held
	 *                                     since the start, and the callback the code was issued against.
	 *
	 * @return string The credential UUID, which is the credentialRef apps hold.
	 *
	 * @throws InvalidArgumentException When the claims name a provider that cannot be connected.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
	 */
	#[\Override]
	public function complete(array $claims, OAuth2CodeGrant $grant): string {
		$provider = $this->oauth2Provider(providerId: (string)($claims['p'] ?? ''));

		return $this->completion->connect(provider: $provider, claims: $claims, grant: $grant);
	}//end complete()

	/**
	 * Revoke a connection upstream where the provider has a revoke endpoint.
	 *
	 * Best effort by contract: the local disable must happen whether or not the
	 * provider is reachable, so a network failure here is reported, not fatal.
	 *
	 * @param OAuth2Revocation $revocation The catalogue provider entry, the credential's serialised data, and its UUID
	 *                                     and scope.
	 *
	 * @return string An empty string on success, or a secret-free reason the revoke failed.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-disconnecting-revokes-upstream-where-it-can-and-disables-locally
	 */
	#[\Override]
	public function revokeUpstream(OAuth2Revocation $revocation): string {
		return $this->revoker->revoke(revocation: $revocation);
	}//end revokeUpstream()
}//end class
