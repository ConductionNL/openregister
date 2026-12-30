<?php

/**
 * Rotates an OAuth2 token set: spends the refresh token and keeps the result.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * One rotation of a token set, run by {@see OAuth2RefreshService} while it holds
 * the credential's lock: the refresh token is spent at the token endpoint, the
 * rotated set is kept in custody, and a lost grant moves the credential to
 * `relink_needed` exactly once.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) {@see OAuth2TokenSet} is built from a token response through a named constructor.
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
 */
final class OAuth2TokenRotation {

	/**
	 * Constructor.
	 *
	 * @param OAuth2TokenSetCustody  $custody  Reads the stored token set and writes a rotated one back.
	 * @param CredentialRelinkMarker $relink   Moves a credential whose grant is gone to relink_needed.
	 * @param OAuth2RefreshExchange  $exchange The token request and the classification of its failures.
	 */
	public function __construct(
		public readonly OAuth2TokenSetCustody $custody,
		private readonly CredentialRelinkMarker $relink,
		private readonly OAuth2RefreshExchange $exchange,
	) {
	}//end __construct()

	/**
	 * Exchange the refresh token and store the result.
	 *
	 * @param OAuth2RefreshTarget $target The credential being refreshed.
	 * @param OAuth2TokenSet $current The set being replaced.
	 *
	 * @return OAuth2TokenSet The rotated set.
	 *
	 * @throws CredentialRelinkRequiredException When the provider says the grant is gone.
	 * @throws CredentialUpstreamException When the exchange failed for any other reason.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
	 */
	public function rotate(OAuth2RefreshTarget $target, OAuth2TokenSet $current): OAuth2TokenSet {
		$refreshToken = $this->refreshTokenOf(target: $target, current: $current);
		$response = $this->redeemOrRelink(target: $target, refreshToken: $refreshToken);
		$rotated = OAuth2TokenSet::fromResponse(
			response: $response,
			options: new TokenResponseOptions(requestedScopes: $current->getScopes(), previous: $current)
		);
		$this->custody->persist(address: new TokenSetAddress(credentialId: $target->credentialId, scope: $target->scope), set: $rotated);

		return $rotated;
	}//end rotate()

	/**
	 * The refresh token to spend, moving a set that has none to `relink_needed`.
	 *
	 * @param OAuth2RefreshTarget $target The credential being refreshed.
	 * @param OAuth2TokenSet $current The set being replaced.
	 *
	 * @return string The refresh token.
	 *
	 * @throws CredentialRelinkRequiredException When the set carries no refresh token.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	private function refreshTokenOf(OAuth2RefreshTarget $target, OAuth2TokenSet $current): string {
		$refreshToken = $current->getRefreshToken();
		if ($refreshToken === null) {
			$this->relink->mark(target: $target, reason: 'no_refresh_token');
			throw new CredentialRelinkRequiredException(message: 'credential ' . $target->credentialId . ' has no refresh token');
		}

		return $refreshToken;
	}//end refreshTokenOf()

	/**
	 * Spend the refresh token, moving the credential to `relink_needed` when the grant is gone.
	 *
	 * @param OAuth2RefreshTarget $target The credential being refreshed.
	 * @param string $refreshToken The refresh token being spent.
	 *
	 * @return array<string, mixed> The decoded token response.
	 *
	 * @throws CredentialRelinkRequiredException When the provider answered `invalid_grant`.
	 * @throws CredentialUpstreamException On any other failure.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	private function redeemOrRelink(OAuth2RefreshTarget $target, #[\SensitiveParameter] string $refreshToken): array {
		try {
			return $this->exchange->redeemFor(target: $target, refreshToken: $refreshToken);
		} catch (CredentialRelinkRequiredException $grantGone) {
			$this->relink->mark(target: $target, reason: OAuth2RefreshExchange::TERMINAL_ERROR);
			throw $grantGone;
		}
	}//end redeemOrRelink()
}//end class
