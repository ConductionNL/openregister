<?php

/**
 * Keeps the OAuth2 token set of a credential: reads it from custody and writes a rotated one back.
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
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-oauth2-token-set-is-stored-as-one-opaque-secret-in-the-custody-leaf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The custody side of an OAuth2 refresh: the token set read from the credential
 * store, and a new one written under the stored credential's uuid with its
 * non-secret metadata mirrored onto the credential object.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) {@see OAuth2TokenSet} decodes a stored document through a named constructor.
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-oauth2-token-set-is-stored-as-one-opaque-secret-in-the-custody-leaf
 */
final class OAuth2TokenSetCustody {

	/**
	 * Constructor.
	 *
	 * @param CredentialStore          $credentialStore The secret store holding the token set.
	 * @param CredentialMetadataMirror $mirror          Finds the stored credential and writes its metadata.
	 */
	public function __construct(
		private readonly CredentialStore $credentialStore,
		private readonly CredentialMetadataMirror $mirror,
	) {
	}//end __construct()

	/**
	 * The token set stored for a credential.
	 *
	 * @param string $credentialId The credential UUID.
	 * @param string $scope        The credential scope.
	 *
	 * @return OAuth2TokenSet The decoded set.
	 *
	 * @throws CredentialAccessDeniedException When nothing usable is stored.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-oauth2-token-set-is-stored-as-one-opaque-secret-in-the-custody-leaf
	 */
	public function storedSet(string $credentialId, string $scope): OAuth2TokenSet {
		$stored = $this->credentialStore->get($credentialId, $scope);
		if ($stored === null || $stored === '') {
			throw new CredentialAccessDeniedException(message: 'no token set stored for credential');
		}

		try {
			return OAuth2TokenSet::fromStoredJson(stored: $stored);
		} catch (InvalidArgumentException $malformed) {
			// The message names the decode failure and never quotes the value, which
			// is why it is safe to pass on: OAuth2TokenSet is written to guarantee that.
			throw new CredentialAccessDeniedException(
				message: 'stored token set is unusable: ' . $malformed->getMessage(),
				previous: $malformed
			);
		}
	}//end storedSet()

	/**
	 * Store a token set under the stored credential's uuid and mirror its metadata.
	 *
	 * @param TokenSetAddress $address The credential identifier and scope.
	 * @param OAuth2TokenSet  $set     The set to store.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the credential is not stored.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-oauth2-token-set-is-stored-as-one-opaque-secret-in-the-custody-leaf
	 */
	public function persist(TokenSetAddress $address, OAuth2TokenSet $set): void {
		// The secret is kept under the uuid of the stored credential, not under the identifier as sent.
		$uuid = $this->mirror->uuidOf(credentialId: $address->credentialId);
		$this->credentialStore->put($uuid, $set->toStoredJson(), $address->scope);

		$this->mirror->write(credentialId: $uuid, metadata: self::mirroredMetadata(set: $set));
	}//end persist()

	/**
	 * The non-secret metadata of a freshly stored token set.
	 *
	 * @param OAuth2TokenSet $set The stored set.
	 *
	 * @return array<string, mixed>
	 */
	private static function mirroredMetadata(OAuth2TokenSet $set): array {
		return [
			'status' => 'active',
			'scopes' => $set->getScopes(),
			'account' => $set->getAccount(),
			'expiresAt' => $set->getExpiresAt()?->format(DATE_ATOM),
			'lastRefreshedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			'lastError' => '',
		];
	}//end mirroredMetadata()
}//end class
