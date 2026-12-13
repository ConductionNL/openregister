<?php

/**
 * OwnerVaultSecretReader: read a personal credential's secret from its owner's vault.
 *
 * Nextcloud's credential vault keys a personal secret by the owning user. A call the
 * broker admitted through a share runs as the recipient, so a read keyed by the
 * signed-in user finds nothing (shared-credentials-and-flows 10.1). A store that keys
 * by user implements this read; the broker calls it only after a call is admitted.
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
 * Reads a personal secret under a named owner instead of the signed-in user.
 */
interface OwnerVaultSecretReader {
	/**
	 * The secret stored for a personal credential in its owner's vault.
	 *
	 * @param string $uuid     The credential object's UUID (the vault key).
	 * @param string $ownerUid The user id that owns the credential.
	 *
	 * @return string|null The secret, or null when nothing is stored.
	 */
	public function getForOwner(string $uuid, string $ownerUid): ?string;

	/**
	 * The fields stored for a personal credential in its owner's vault, in
	 * CredentialFieldReader::getFields() shape.
	 *
	 * @param string $uuid     The credential object's UUID (the vault key).
	 * @param string $ownerUid The user id that owns the credential.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null when nothing is stored.
	 */
	public function getFieldsForOwner(string $uuid, string $ownerUid): ?array;
}//end interface
