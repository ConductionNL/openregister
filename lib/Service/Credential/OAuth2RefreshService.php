<?php

/**
 * OAuth2RefreshService — keeps an `oauth2-token-set` credential usable.
 *
 * Owns everything that happens between "a caller wants to make a brokered call" and
 * "there is a valid access token to inject": decoding the stored set, deciding
 * whether the refresh margin has been crossed, taking the per-credential lock,
 * exchanging the refresh token at the catalogue's token endpoint, rotating the
 * stored set, and deciding what a failure means.
 *
 * Two ordering rules carry most of the safety here.
 *
 * THE CUSTODY WRITE HAPPENS BEFORE THE OBJECT UPDATE. The leaf and the object are
 * two stores with no shared transaction, so one of them is written first and the
 * other may fail. Writing the leaf first means the worst outcome is an object whose
 * `expiresAt` is stale, which the next read corrects from the leaf. The other order
 * would leave an object claiming a token the leaf does not hold, which reads as a
 * healthy connection and fails at call time.
 *
 * ONLY `invalid_grant` IS TERMINAL. A 500 or a timeout from a token endpoint is the
 * provider having a bad day; treating it as a revoked grant would relink every
 * connection on the instance during somebody else's incident. So a transient failure
 * raises {@see CredentialUpstreamException} and leaves the credential `active`,
 * while `invalid_grant` moves it to `relink_needed` exactly once and every later
 * call fails closed without contacting the provider at all.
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

use Psr\Log\LoggerInterface;

/**
 * Refreshes and rotates OAuth2 token sets on behalf of the broker.
 *
 * The token request itself, and the classification of its failures, live in
 * {@see OAuth2RefreshExchange}; this class owns the lock, the custody write and
 * the relink bookkeeping around it.
 */
class OAuth2RefreshService implements OAuth2CredentialSweepInterface {
	/**
	 * The stored-set reader and the token rotation.
	 *
	 * @var OAuth2RefreshParts
	 */
	private readonly OAuth2RefreshParts $parts;

	/**
	 * How far ahead of an access token's expiry a refresh becomes due, in seconds.
	 *
	 * A constant rather than a setting: a per-install margin is one more value that
	 * can be set wrong, and no provider in the catalogue issues an access token with
	 * a life shorter than five minutes.
	 *
	 * @var integer
	 */
	public const REFRESH_MARGIN_SECONDS = 120;

	/**
	 * How far ahead of expiry the daily sweep refreshes a token set, in seconds.
	 *
	 * Two days, so a token with a sixty-day life is rotated well before it lapses
	 * even if nothing reads it, and a token with a one-hour life is left to the read
	 * path, which will have refreshed it long before the sweep next runs.
	 *
	 * @var integer
	 */
	public const SWEEP_WINDOW_SECONDS = 172800;

	/**
	 * Constructor.
	 *
	 * @param OAuth2RefreshStores $stores The token-set store and the credential object store.
	 * @param CredentialLock      $lock   Excludes a second concurrent rotation of one credential.
	 * @param OAuth2RefreshSteps  $steps  The refresh exchange and the relink notifier.
	 * @param LoggerInterface     $logger Secret-free diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OAuth2RefreshStores $stores,
		private readonly CredentialLock $lock,
		private readonly OAuth2RefreshSteps $steps,
		private readonly LoggerInterface $logger,
	) {
		$this->parts = new OAuth2RefreshParts(stores: $stores, lock: $lock, steps: $steps, logger: $logger);
	}//end __construct()

	/**
	 * Return an access token that is valid now, refreshing first when it is not.
	 *
	 * @param OAuth2RefreshTarget $target The credential's serialised data (must carry an `id`/`uuid`), its catalogue
	 *                                    provider entry, its UUID and scope, and the asserted user for a sessionless caller.
	 *
	 * @return string The access token to inject.
	 *
	 * @throws CredentialUpstreamException When the token endpoint could not be reached or refused transiently.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-brokered-call-refreshes-an-expiring-token-set-before-it-is-used
	 */
	public function accessTokenFor(OAuth2RefreshTarget $target): string {
		return $this->validAccessToken(target: $target);
	}//end accessTokenFor()

	/**
	 * The access token of a target, refreshed first when it is about to expire.
	 *
	 * @param OAuth2RefreshTarget $target The credential being read.
	 *
	 * @return string The access token to inject.
	 *
	 * @throws CredentialUpstreamException When the provider cannot be reached.
	 */
	private function validAccessToken(OAuth2RefreshTarget $target): string {
		$this->parts->stored->assertNotBlocked(credential: $target->credential, credentialId: $target->credentialId);

		$set = $this->parts->stored->read(credentialId: $target->credentialId, scope: $target->scope);
		if ($set->needsRefresh(marginSeconds: self::REFRESH_MARGIN_SECONDS) === false) {
			return $set->getAccessToken();
		}

		if ($this->lock->acquire($target->credentialId) === false) {
			return $this->afterContention(target: $target);
		}

		return $this->parts->rotation->rotateLocked(target: $target, current: $set)->getAccessToken();
	}//end accessTokenFor()

	/**
	 * Refresh one credential unconditionally, for the daily sweep.
	 *
	 * @param array<string, mixed> $credential The credential object's serialised data.
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 * @param string $credentialId The credential UUID.
	 * @param string $scope The credential scope.
	 *
	 * @return boolean True when a rotation happened, false when the credential was outside the sweep window.
	 *
	 * @throws Throwable Whatever the rotation raised; the sweep decides what to do with it.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-daily-job-refreshes-active-token-sets-before-they-expire
	 */
	#[\Override]
	public function sweepCredential(array $credential, array $provider, string $credentialId, string $scope): bool {
		$address = new TokenSetAddress(credentialId: $credentialId, scope: $scope);
		$owner   = $this->nullIfEmpty(value: trim((string)($credential['owner'] ?? '')));

		return $this->sweep(target: new OAuth2RefreshTarget(credential: $credential, provider: $provider, address: $address, actingUserId: $owner));
	}//end sweepCredential()

	/**
	 * Rotate a target that is inside the sweep window and not already being rotated.
	 *
	 * @param OAuth2RefreshTarget $target The credential being swept; acts as its owner.
	 *
	 * @return boolean True when a rotation happened.
	 *
	 */
	private function sweep(OAuth2RefreshTarget $target): bool {
		$this->parts->stored->assertNotBlocked(credential: $target->credential, credentialId: $target->credentialId);

		$set = $this->parts->stored->read(credentialId: $target->credentialId, scope: $target->scope);
		if ($set->needsRefresh(marginSeconds: self::SWEEP_WINDOW_SECONDS) === false) {
			return false;
		}

		if ($this->lock->acquire($target->credentialId) === false) {
			// The read path is already rotating it. Leaving it to them is the whole
			// point of the lock; the next sweep picks up anything they did not finish.
			return false;
		}

		$this->parts->rotation->rotateLocked(target: $target, current: $set);

		return true;
	}//end sweepCredential()

	/**
	 * Read and decode the stored token set.
	 *
	 * @param string $credentialId The credential UUID.
	 * @param string $scope The credential scope.
	 *
	 * @return OAuth2TokenSet The decoded set.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-oauth2-token-set-is-stored-as-one-opaque-secret-in-the-custody-leaf
	 */
	public function storedSet(string $credentialId, string $scope): OAuth2TokenSet {
		return $this->parts->stored->read(credentialId: $credentialId, scope: $scope);
	}//end storedSet()

	/**
	 * Persist a token set and mirror its non-secret metadata onto the credential object.
	 *
	 * The custody write happens FIRST and the object update only after it returned,
	 * so a failed custody write never leaves the object claiming a token the leaf
	 * does not hold.
	 *
	 * The mirrored metadata marks the credential `active`, which is also what a
	 * re-authorisation repairing it in place needs.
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
		$this->parts->rotation->persist(address: $address, set: $set);
	}//end persist()

	/**
	 * Wait for the refresh that holds the lock, then use its result or refresh once more.
	 *
	 * @param OAuth2RefreshTarget $target The credential being read.
	 *
	 * @return string The access token.
	 *
	 * @throws CredentialUpstreamException When the lock is still held and the token still expiring.
	 */
	private function afterContention(OAuth2RefreshTarget $target): string {
		$this->lock->waitForRelease($target->credentialId);
		$set = $this->parts->stored->read(credentialId: $target->credentialId, scope: $target->scope);
		if ($set->needsRefresh(marginSeconds: self::REFRESH_MARGIN_SECONDS) === false) {
			return $set->getAccessToken();
		}

		if ($this->lock->acquire($target->credentialId) === false) {
			throw new CredentialUpstreamException(message: 'refresh lock is held and the token is still expiring');
		}

		return $this->parts->rotation->rotateLocked(target: $target, current: $set)->getAccessToken();
	}//end afterContention()

	/**
	 * Return null for an empty string, so an absent owner is not asserted as one.
	 *
	 * @param string $value The candidate.
	 *
	 * @return string|null The value, or null when it is empty.
	 *
	 * @spec exclude private coercion helper with no behaviour of its own
	 */
	private function nullIfEmpty(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullIfEmpty()
}//end class
