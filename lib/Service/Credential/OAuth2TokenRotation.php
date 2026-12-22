<?php

/**
 * OAuth2TokenRotation — spends a refresh token and stores the rotated token set.
 *
 * Split out of {@see OAuth2RefreshService}: that class decides WHEN a set is refreshed;
 * this one performs the exchange, the custody write and the relink bookkeeping.
 * The custody write happens before the object update, and only `invalid_grant`
 * moves a credential to `relink_needed`.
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

use Throwable;

/**
 * Rotates an OAuth2 token set under the per-credential lock.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) One static call, to a named constructor:
 * {@see OAuth2TokenSet} decodes a provider response and has no instance to call.
 */
final class OAuth2TokenRotation {
	/**
	 * Constructor.
	 *
	 * @param OAuth2RefreshStores     $stores The token-set store.
	 * @param CredentialLock          $lock   Excludes a second concurrent rotation of one credential.
	 * @param OAuth2RefreshExchange   $exchange The refresh exchange.
	 * @param OAuth2CredentialMirror  $mirror The credential object's metadata mirror.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OAuth2RefreshStores $stores,
		private readonly CredentialLock $lock,
		private readonly OAuth2RefreshExchange $exchange,
		private readonly OAuth2CredentialMirror $mirror,
	) {
	}//end __construct()

	/**
	 * Persist a token set and mirror its non-secret metadata onto the credential object.
	 *
	 * The custody write happens FIRST and the object update only after it returned,
	 * so a failed custody write never leaves the object claiming a token the leaf
	 * does not hold.
	 *
	 * @param TokenSetAddress $address Where the set is held: the credential and its scope.
	 * @param OAuth2TokenSet  $set     The set to store.
	 *
	 * @return void
	 *
	 * @throws Throwable When the custody write fails; the object is then left untouched.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
	 */
	public function persist(TokenSetAddress $address, OAuth2TokenSet $set): void {
		// The secret is kept under the uuid of the stored credential, not under the identifier as sent.
		$uuid = $this->mirror->uuidOf(credentialId: $address->credentialId);
		$this->stores->credentialStore->put($uuid, $set->toStoredJson(), $address->scope);

		$this->mirror->mirrorSet(credentialId: $uuid, set: $set);
	}//end persist()

	/**
	 * Rotate a set whose lock the caller already holds, releasing the lock afterwards.
	 *
	 * @param OAuth2RefreshTarget $target  The credential being refreshed.
	 * @param OAuth2TokenSet      $current The set being replaced.
	 *
	 * @return OAuth2TokenSet The rotated set.
	 *
	 * @throws CredentialRelinkRequiredException When the provider says the grant is gone.
	 * @throws CredentialUpstreamException When the exchange failed for any other reason.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
	 */
	public function rotateLocked(OAuth2RefreshTarget $target, OAuth2TokenSet $current): OAuth2TokenSet {
		try {
			return $this->rotate(target: $target, current: $current);
		} finally {
			$this->lock->release($target->credentialId);
		}
	}//end rotateLocked()

	/**
	 * Exchange the refresh token and store the result.
	 *
	 * @param OAuth2RefreshTarget $target  The credential being refreshed.
	 * @param OAuth2TokenSet      $current The set being replaced.
	 *
	 * @return OAuth2TokenSet The rotated set.
	 *
	 * @throws CredentialRelinkRequiredException When the provider says the grant is gone.
	 * @throws CredentialUpstreamException When the exchange failed for any other reason.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
	 */
	private function rotate(OAuth2RefreshTarget $target, OAuth2TokenSet $current): OAuth2TokenSet {
		$refreshToken = $this->refreshTokenOf(target: $target, current: $current);
		$response = $this->redeemOrRelink(target: $target, refreshToken: $refreshToken);
		$rotated = OAuth2TokenSet::fromResponse(
			response: $response,
			options: new TokenResponseOptions(requestedScopes: $current->getScopes(), previous: $current)
		);
		$this->persist(address: new TokenSetAddress(credentialId: $target->credentialId, scope: $target->scope), set: $rotated);

		return $rotated;
	}//end rotate()

	/**
	 * The refresh token to spend, moving a set that has none to `relink_needed`.
	 *
	 * @param OAuth2RefreshTarget $target  The credential being refreshed.
	 * @param OAuth2TokenSet      $current The set being replaced.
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
			$this->mirror->markRelinkNeeded(credential: $target->credential, credentialId: $target->credentialId, reason: 'no_refresh_token');
			throw new CredentialRelinkRequiredException(message: 'credential ' . $target->credentialId . ' has no refresh token');
		}

		return $refreshToken;
	}//end refreshTokenOf()

	/**
	 * Spend the refresh token, moving the credential to `relink_needed` when the grant is gone.
	 *
	 * @param OAuth2RefreshTarget $target       The credential being refreshed.
	 * @param string              $refreshToken The refresh token being spent.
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
			$this->mirror->markRelinkNeeded(credential: $target->credential, credentialId: $target->credentialId, reason: OAuth2RefreshExchange::TERMINAL_ERROR);
			throw $grantGone;
		}
	}//end redeemOrRelink()
}//end class
