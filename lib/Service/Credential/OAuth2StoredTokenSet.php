<?php

/**
 * OAuth2StoredTokenSet: reads the stored token set of a credential and refuses a blocked one.
 *
 * Split out of {@see OAuth2RefreshService}, which decides when a set is refreshed.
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
 * Reads the token set stored for a credential and refuses a credential that must be re-authorised.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) One static call, to a named constructor:
 * {@see OAuth2TokenSet} decodes a stored document and has no instance to call.
 */
final class OAuth2StoredTokenSet {
	/**
	 * Credential statuses that stop every call until the user re-authorises.
	 *
	 * @var array<int, string>
	 */
	public const BLOCKING_STATUSES = ['relink_needed', 'disabled'];

	/**
	 * Constructor.
	 *
	 * @param OAuth2RefreshStores $stores The credential stores.
	 */
	public function __construct(
		private readonly OAuth2RefreshStores $stores,
	) {
	}//end __construct()

	/**
	 * Decode the token set stored for a credential.
	 *
	 * @param string $credentialId The credential identifier.
	 * @param string $scope        The custody scope.
	 *
	 * @return OAuth2TokenSet The stored set.
	 *
	 * @throws CredentialAccessDeniedException When nothing usable is stored.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-refresh-runs-under-a-per-credential-lock-and-rotates-atomically
	 */
	public function read(string $credentialId, string $scope): OAuth2TokenSet {
		$stored = $this->stores->credentialStore->get($credentialId, $scope);
		if ($stored === null || $stored === '') {
			throw new CredentialAccessDeniedException(message: 'no token set stored for credential');
		}

		try {
			return OAuth2TokenSet::fromStoredJson(stored: $stored);
		} catch (InvalidArgumentException $malformed) {
			// The message names the decode failure and never quotes the value.
			throw new CredentialAccessDeniedException(
				message: 'stored token set is unusable: ' . $malformed->getMessage(),
				previous: $malformed
			);
		}
	}//end read()

	/**
	 * Refuse a credential whose status blocks every call.
	 *
	 * @param array<string, mixed> $credential   The stored credential object.
	 * @param string               $credentialId The credential identifier.
	 *
	 * @return void
	 *
	 * @throws CredentialRelinkRequiredException When the credential must be re-authorised.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-an-invalid-grant-moves-the-credential-to-relink-needed-and-fails-closed
	 */
	public function assertNotBlocked(array $credential, string $credentialId): void {
		$status = (string)($credential['status'] ?? 'active');
		if (in_array($status, self::BLOCKING_STATUSES, true) === true) {
			throw new CredentialRelinkRequiredException(
				message: 'credential ' . $credentialId . ' is ' . $status . ' and must be re-authorised'
			);
		}
	}//end assertNotBlocked()
}//end class
