<?php

/**
 * NextcloudVaultCredentialStore — the first {@see CredentialStore} leaf.
 *
 * Backs the credential-broker secret store with Nextcloud's native encrypted
 * credential vault (`OCP\Security\ICredentialsManager`), which encrypts at rest.
 * The vault OWNER the secret is stored under is derived from the credential's
 * scope by the single shared {@see vaultOwner()} selector (used at BOTH write and
 * read, so the two paths cannot drift — credential-broker-organisation-scope D2):
 *
 *   - `personal` (the default): the CURRENT user's id — so only the owning user
 *     can ever read or delete their own credential's secret (design.md D1/D3,
 *     ADR-005: no custom secret storage). Byte-for-byte the pre-existing path.
 *   - `organisation`: the reserved SYSTEM identity (empty-string user — Nextcloud's
 *     supported system-credential namespace) — so no user owns the shared secret,
 *     membership changes never orphan it, and different organisations never collide
 *     (the UUID key is unique). Access is gated by the broker guards BEFORE the
 *     vault is read, so the key is never itself a capability.
 *
 * The key is always `openregister/credential/<uuid>`. The raw secret is only ever
 * in memory here; it is never logged.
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

use OCP\IUserSession;
use OCP\Security\ICredentialsManager;

/**
 * Per-user encrypted-vault implementation of the credential secret store.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */
class NextcloudVaultCredentialStore implements CredentialStore, CredentialFieldReader, OwnerVaultSecretReader, OwnerVaultSecretWriter {
	/**
	 * Vault key prefix for a credential secret (namespaced under the app).
	 *
	 * @var string
	 */
	private const KEY_PREFIX = 'openregister/credential/';

	/**
	 * The credential scope that stores its secret under the reserved system identity.
	 *
	 * @var string
	 */
	private const SCOPE_ORGANISATION = 'organisation';

	/**
	 * The reserved Nextcloud system-credential identity (empty-string user).
	 *
	 * @var string
	 */
	private const SYSTEM_IDENTITY = '';

	/**
	 * Constructor.
	 *
	 * @param ICredentialsManager $credentialsManager The NC encrypted per-user vault.
	 * @param IUserSession $userSession The current user session (scopes the vault key).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ICredentialsManager $credentialsManager,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Store (or overwrite) the secret for a credential under its scope's vault owner.
	 *
	 * @param string $uuid The owning `credential` object's UUID.
	 * @param string $secret The raw secret to store.
	 * @param string $scope The credential scope (`personal`|`organisation`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function put(string $uuid, #[\SensitiveParameter] string $secret, string $scope = 'personal'): void {
		$this->credentialsManager->store(
			$this->vaultOwner(scope: $scope),
			self::KEY_PREFIX . $uuid,
			$secret
		);
	}//end put()

	/**
	 * Retrieve the secret for a credential from its scope's vault owner.
	 *
	 * @param string $uuid The owning `credential` object's UUID.
	 * @param string $scope The credential scope (`personal`|`organisation`).
	 *
	 * @return string|null The raw secret, or null when absent / not a string.
	 *
	 * @throws CredentialAccessDeniedException When a personal credential is asked for without a session user.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function get(string $uuid, string $scope = 'personal'): ?string {
		$value = $this->credentialsManager->retrieve(
			$this->vaultOwner(scope: $scope),
			self::KEY_PREFIX . $uuid
		);

		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end get()

	/**
	 * Store (or overwrite) a personal secret in its owner's vault, whoever is signed in.
	 *
	 * @param string $uuid     The credential object's UUID (the vault key).
	 * @param string $secret   The raw secret. Never logged.
	 * @param string $ownerUid The owning user id; blank is the system identity and is refused here.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the owner is blank.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-personal-secret-rewritten-without-the-owners-session-lands-in-the-owners-vault
	 */
	#[\Override]
	public function putForOwner(string $uuid, #[\SensitiveParameter] string $secret, string $ownerUid): void {
		// A blank owner is the system identity, which holds organisation secrets only.
		if (trim($ownerUid) === '') {
			throw new CredentialAccessDeniedException(message: 'A personal credential cannot be stored without its owner.');
		}

		$this->credentialsManager->store($ownerUid, self::KEY_PREFIX . $uuid, $secret);
	}//end putForOwner()

	/**
	 * The secret stored for a personal credential in its owner's vault.
	 *
	 * @param string $uuid     The credential object's UUID (the vault key).
	 * @param string $ownerUid The user id that owns the credential.
	 *
	 * @return string|null The secret, or null when nothing is stored.
	 */
	#[\Override]
	public function getForOwner(string $uuid, string $ownerUid): ?string {
		// A blank owner is the system identity, which holds organisation secrets only.
		if (trim($ownerUid) === '') {
			return null;
		}

		$value = $this->credentialsManager->retrieve($ownerUid, self::KEY_PREFIX . $uuid);
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end getForOwner()

	/**
	 * The fields stored for a personal credential in its owner's vault.
	 *
	 * @param string $uuid     The credential object's UUID (the vault key).
	 * @param string $ownerUid The user id that owns the credential.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null when nothing is stored.
	 */
	#[\Override]
	public function getFieldsForOwner(string $uuid, string $ownerUid): ?array {
		$value = $this->getForOwner(uuid: $uuid, ownerUid: $ownerUid);
		if ($value === null) {
			return null;
		}

		return [self::FIELD_KEY => ['value' => $value, 'secret' => true]];
	}//end getFieldsForOwner()

	/**
	 * The vault holds one opaque string per credential, so its only field is `key`.
	 *
	 * @param string $uuid  The owning `credential` object's UUID.
	 * @param string $scope The credential scope (`personal`|`organisation`).
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The `key` field, or null when absent.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	#[\Override]
	public function getFields(string $uuid, string $scope = 'personal'): ?array {
		$value = $this->get(uuid: $uuid, scope: $scope);
		if ($value === null) {
			return null;
		}

		return [self::FIELD_KEY => ['value' => $value, 'secret' => true]];
	}//end getFields()

	/**
	 * Delete the secret for a credential from its scope's vault owner.
	 *
	 * @param string $uuid The owning `credential` object's UUID.
	 * @param string $scope The credential scope (`personal`|`organisation`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function delete(string $uuid, string $scope = 'personal'): void {
		$this->credentialsManager->delete(
			$this->vaultOwner(scope: $scope),
			self::KEY_PREFIX . $uuid
		);
	}//end delete()

	/**
	 * The single shared scope→vault-owner selector (used at write AND read).
	 *
	 * An `organisation` credential stores under the reserved system identity
	 * (empty-string user) so no user owns the shared secret; every other scope
	 * (`personal`, or absent) stores under the current session user — byte-for-byte
	 * the pre-existing behaviour. Keeping this the ONLY place the mapping is made
	 * guarantees write and read cannot drift (design D2).
	 *
	 * A personal credential without a session user has no owner to read it
	 * under. It fails closed with an explicit refusal (#2718) instead of
	 * falling back to the system identity, the organisation namespace, where
	 * it would silently miss (or, written, land in the shared namespace).
	 * Background callers act through the broker's actingUserId paths.
	 *
	 * @param string $scope The credential scope (`personal`|`organisation`).
	 *
	 * @return string The vault owner id (system identity or current user id).
	 *
	 * @throws CredentialAccessDeniedException When a personal credential is asked for without a session user.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	private function vaultOwner(string $scope): string {
		if ($scope === self::SCOPE_ORGANISATION) {
			return self::SYSTEM_IDENTITY;
		}

		$uid = $this->currentUserId();
		if ($uid === self::SYSTEM_IDENTITY) {
			throw new CredentialAccessDeniedException(
				message: 'A personal credential cannot be read or stored without a signed-in user; pass the acting user.'
			);
		}

		return $uid;
	}//end vaultOwner()

	/**
	 * Resolve the current user's id for per-user vault scoping.
	 *
	 * @return string The current user's UID, or an empty string when unauthenticated.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function currentUserId(): string {
		return ($this->userSession->getUser()?->getUID() ?? '');
	}//end currentUserId()
}//end class
