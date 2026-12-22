<?php

/**
 * OAuth2TokenCustody: writes a token set to custody and mirrors its state onto the credential object.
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

/**
 * The custody write and the object mirror of a token rotation.
 */
final class OAuth2TokenCustody {
	/**
	 * Constructor.
	 *
	 * @param OAuth2RefreshStores    $stores The token-set store.
	 * @param OAuth2CredentialMirror $mirror The credential object's metadata mirror.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OAuth2RefreshStores $stores,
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
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
	 */
	public function persist(TokenSetAddress $address, OAuth2TokenSet $set): void {
		// The secret is kept under the uuid of the stored credential, not under the identifier as sent.
		$uuid = $this->mirror->uuidOf(credentialId: $address->credentialId);
		$this->stores->credentialStore->put($uuid, $set->toStoredJson(), $address->scope);

		$this->mirror->mirrorSet(credentialId: $uuid, set: $set);
	}//end persist()

	/**
	 * Move a credential to `relink_needed` and tell its owner.
	 *
	 * @param OAuth2RefreshTarget $target The credential being refreshed.
	 * @param string              $reason The provider's OAuth2 error code.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	public function markRelinkNeeded(OAuth2RefreshTarget $target, string $reason): void {
		$this->mirror->markRelinkNeeded(target: $target, reason: $reason);
	}//end markRelinkNeeded()
}//end class
