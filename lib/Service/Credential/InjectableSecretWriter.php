<?php

/**
 * InjectableSecretWriter: rewrite an admitted inject-only secret in place.
 *
 * The broker admits the caller (access guard, allowed app) and checks that the
 * credential holds a plain inject-only secret; this class then does the write:
 * trimmed, refused when empty, under the per-credential lock, and for a personal
 * credential into its OWNER's vault rather than the signed-in user's.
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
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * Writes a new secret over an existing credential, under its lock.
 */
class InjectableSecretWriter {

	/**
	 * How long a rewrite may hold the lock, in seconds; a write is one store call.
	 */
	private const LOCK_TTL_SECONDS = 10;

	/**
	 * Constructor.
	 *
	 * @param CredentialStore $store The secret store leaf.
	 * @param CredentialLock  $lock  Excludes a second concurrent rotation of one credential.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialStore $store,
		private readonly CredentialLock $lock,
	) {
	}//end __construct()

	/**
	 * Write the secret over the credential's stored one.
	 *
	 * @param string $uuid   The stored credential's uuid (the vault key).
	 * @param string $secret The new secret; surrounding whitespace is trimmed.
	 * @param string $scope  `personal` or `organisation`.
	 * @param string $owner  The credential's owner; required for a personal credential.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the secret is empty, another rewrite holds the lock, or a personal credential has no owner.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-concurrent-rewrite-loses-the-lock-and-re-reads
	 */
	public function write(string $uuid, #[\SensitiveParameter] string $secret, string $scope, string $owner): void {
		$secret = trim($secret);
		if ($secret === '') {
			throw new CredentialAccessDeniedException(message: 'An empty secret is not stored.');
		}

		if ($this->lock->acquire(credentialId: $uuid, ttlSeconds: self::LOCK_TTL_SECONDS) === false) {
			throw new CredentialAccessDeniedException(message: 'Another rewrite of this credential is in progress; read it again.');
		}

		try {
			$this->put(uuid: $uuid, secret: $secret, scope: $scope, owner: $owner);
		} finally {
			$this->lock->release(credentialId: $uuid);
		}
	}//end write()

	/**
	 * Set and unset fields of the credential's JSON document, read and written under one lock.
	 *
	 * The read happens inside the lock, so no other rewrite or field update of
	 * this credential can land between the read and the write. A caller that
	 * passes the version it read is refused when the document changed since.
	 * When the lock is held, this waits briefly for it once before refusing.
	 *
	 * @param CredentialSlot          $slot    Where the credential's secret is stored.
	 * @param CredentialFieldChanges  $changes The fields to set and unset.
	 * @param callable(): (string|null) $read  Reads the stored document.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws CredentialFieldConflictException When another write holds the lock or the document changed since it was read.
	 * @throws CredentialAccessDeniedException  When the stored value is not a JSON object, or a personal credential has no owner.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function updateFields(CredentialSlot $slot, CredentialFieldChanges $changes, callable $read): string {
		if ($this->acquireOrWait(uuid: $slot->uuid) === false) {
			throw new CredentialFieldConflictException(message: 'Another write of this credential is in progress; read it again.');
		}

		try {
			$current = $read();
			$this->refuseChangedSinceRead(changes: $changes, current: $current);

			$next = $changes->apply(document: $current);
			$this->put(uuid: $slot->uuid, secret: $next, scope: $slot->scope, owner: $slot->owner);

			return $changes->versionOf(document: $next);
		} finally {
			$this->lock->release(credentialId: $slot->uuid);
		}
	}//end updateFields()

	/**
	 * Refuse a field update whose caller read an older version of the document.
	 *
	 * @param CredentialFieldChanges $changes The fields to set and unset, with the version the caller read.
	 * @param string|null            $current The stored document now.
	 *
	 * @return void
	 *
	 * @throws CredentialFieldConflictException When the document changed since it was read.
	 */
	private function refuseChangedSinceRead(CredentialFieldChanges $changes, #[\SensitiveParameter] ?string $current): void {
		if ($changes->expectedVersion !== null
			&& hash_equals($changes->versionOf(document: $current), $changes->expectedVersion) === false
		) {
			throw new CredentialFieldConflictException(message: 'The credential changed since it was read; read it again.');
		}
	}//end refuseChangedSinceRead()

	/**
	 * Take the credential's lock, or wait once for its holder and try again.
	 *
	 * @param string $uuid The credential uuid.
	 *
	 * @return boolean True when this caller now holds the lock.
	 */
	private function acquireOrWait(string $uuid): bool {
		if ($this->lock->acquire(credentialId: $uuid, ttlSeconds: self::LOCK_TTL_SECONDS) === true) {
			return true;
		}

		$this->lock->waitForRelease(credentialId: $uuid);

		return $this->lock->acquire(credentialId: $uuid, ttlSeconds: self::LOCK_TTL_SECONDS);
	}//end acquireOrWait()

	/**
	 * One store write, into the owner's vault for a personal secret when the store keys by user.
	 *
	 * @param string $uuid   The vault key.
	 * @param string $secret The trimmed secret.
	 * @param string $scope  The credential scope.
	 * @param string $owner  The credential's owner.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When a personal credential has no owner.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-personal-secret-rewritten-without-the-owners-session-lands-in-the-owners-vault
	 */
	private function put(string $uuid, #[\SensitiveParameter] string $secret, string $scope, string $owner): void {
		if ($scope === 'organisation') {
			$this->store->put($uuid, $secret, $scope);
			return;
		}

		if (trim($owner) === '') {
			throw new CredentialAccessDeniedException(message: 'A personal credential without an owner is not rewritten.');
		}

		if ($this->store instanceof OwnerVaultSecretWriter) {
			$this->store->putForOwner($uuid, $secret, $owner);
			return;
		}

		$this->store->put($uuid, $secret, $scope);
	}//end put()
}//end class
