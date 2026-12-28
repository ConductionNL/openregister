<?php

/**
 * OAuth2ConnectCompletion — redeems a verified flow's code and stores the token set.
 *
 * Split out of {@see OAuth2ConnectService}. A FAILED EXCHANGE LEAVES NOTHING BEHIND: nothing is
 * written until the token response is in hand, and the re-authorisation refusals run before
 * the exchange.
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
use RuntimeException;

/**
 * Exchanges an authorization code and mints or overwrites the credential.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) One call, to a named constructor
 * ({@see OAuth2TokenSet}); a value object has no instance to call it on.
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */
class OAuth2ConnectCompletion {
	/**
	 * Resolves the client id and secret for the exchange.
	 *
	 * @var OAuth2ClientResolver
	 */
	private readonly OAuth2ClientResolver $clients;

	/**
	 * Redeems the authorization code at the token endpoint.
	 *
	 * @var OAuth2CodeExchange
	 */
	private readonly OAuth2CodeExchange $exchange;

	/**
	 * Repairs the targeted credential in place or mints a new one.
	 *
	 * @var OAuth2ConnectionWriter
	 */
	private readonly OAuth2ConnectionWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param OAuth2ClientResolver   $clients  Resolves the client id and secret for the exchange.
	 * @param OAuth2CodeExchange     $exchange Redeems the authorization code at the token endpoint.
	 * @param OAuth2ConnectionWriter $writer   Repairs the targeted credential in place or mints a new one.
	 *
	 * @return void
	 */
	public function __construct(
		OAuth2ClientResolver $clients,
		OAuth2CodeExchange $exchange,
		OAuth2ConnectionWriter $writer,
	) {
		$this->clients = $clients;
		$this->exchange = $exchange;
		$this->writer = $writer;
	}//end __construct()

	/**
	 * Redeem a verified flow's code and store the token set it yields.
	 *
	 * @param array<string, mixed> $provider The OAuth2 catalogue provider entry the flow names.
	 * @param array<string, mixed> $claims   The verified state claims.
	 * @param OAuth2CodeGrant      $grant    The code, PKCE verifier and callback.
	 *
	 * @return string The credential UUID.
	 *
	 * @throws RuntimeException When the exchange fails or a re-authorisation would re-point a credential.
	 * @throws InvalidArgumentException When the stored credential cannot be repaired.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
	 */
	public function connect(array $provider, array $claims, OAuth2CodeGrant $grant): string {
		$flow = new OAuth2FlowClaims(claims: $claims);
		$instanceBaseUrl = $flow->pinnedHost();
		$existing = $this->writer->reauthorisationTarget(flow: $flow, instanceBaseUrl: $instanceBaseUrl);

		$client = $this->clientFor(flow: $flow, existing: $existing);
		$response = $this->exchange->redeem(
			redemption: new OAuth2CodeRedemption(provider: $provider, grant: $grant, client: $client, instanceBaseUrl: $instanceBaseUrl)
		);

		$tokenSet = self::tokenSetFrom(response: $response, flow: $flow, provider: $provider);

		return $this->writer->store(
			connection: new RedeemedConnection(provider: $provider, flow: $flow, existing: $existing, tokenSet: $tokenSet)
		);
	}//end connect()

	/**
	 * The token set the provider answered, read against the scopes the flow asked for.
	 *
	 * @param array<string, mixed> $response The token endpoint's answer.
	 * @param OAuth2FlowClaims     $flow     The verified flow claims.
	 * @param array<string, mixed> $provider The OAuth2 catalogue provider entry.
	 *
	 * @return OAuth2TokenSet The token set.
	 */
	private static function tokenSetFrom(array $response, OAuth2FlowClaims $flow, array $provider): OAuth2TokenSet {
		return OAuth2TokenSet::fromResponse(
			response: $response,
			options: new TokenResponseOptions(requestedScopes: $flow->scopes(provider: $provider))
		);
	}//end tokenSetFrom()

	/**
	 * Resolve the client the exchange authenticates as.
	 *
	 * The claims win only where they SAY something. A re-authorisation whose
	 * claims carry no client is reusing the credential's own, and letting an
	 * empty claim overwrite it would strand a per-instance connection: the
	 * stored client id would be gone, and its secret would still be sitting on
	 * the account's own server with nothing left pointing at it.
	 *
	 * @param OAuth2FlowClaims          $flow     The verified state claims.
	 * @param array<string, mixed>|null $existing The credential a repair targets, or null.
	 *
	 * @return array{clientId: string, clientSecret: string|null} The resolved client.
	 *
	 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-re-authorisation-overrides-the-same-credential
	 */
	private function clientFor(OAuth2FlowClaims $flow, ?array $existing): array {
		$providerId = $flow->string(key: 'p');
		$credentialData = array_merge(
			($existing ?? []),
			array_filter(
				['provider' => $providerId, 'clientId' => $flow->trimmed(key: 'cl'), 'clientCredentialRef' => $flow->trimmed(key: 'cr')],
				static fn (string $value): bool => $value !== ''
			)
		);

		return $this->clients->resolve(credential: $credentialData, provider: $providerId, actingUserId: $flow->string(key: 'u'));
	}//end clientFor()
}//end class
