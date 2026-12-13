<?php

/**
 * OwnerVaultSecretWriter: write a personal credential's secret into its owner's vault.
 *
 * Nextcloud's credential vault keys a personal secret by the owning user, and a plain
 * CredentialStore::put() writes to the signed-in user's vault. A rewrite by a trusted
 * in-process caller has no signed-in user, or runs as a share recipient, so it would
 * write where the next read never looks. A store that keys by user implements this
 * write; the broker calls it only after the caller was admitted.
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
 * @spec openspec/changes/broker-rewrites-an-injectable-secret-in-place/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * Writes a personal secret under a named owner instead of the signed-in user.
 */
interface OwnerVaultSecretWriter {
	/**
	 * Store (or overwrite) the secret of a personal credential in its owner's vault.
	 *
	 * @param string $uuid     The credential object's UUID (the vault key).
	 * @param string $secret   The raw secret. Never logged.
	 * @param string $ownerUid The user id that owns the credential; a blank owner is refused.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When the owner is blank.
	 *
	 * @spec openspec/changes/broker-rewrites-an-injectable-secret-in-place/specs/credential-broker/spec.md#scenario-a-personal-secret-rewritten-without-the-owners-session-lands-in-the-owners-vault
	 */
	public function putForOwner(string $uuid, #[\SensitiveParameter] string $secret, string $ownerUid): void;
}//end interface
