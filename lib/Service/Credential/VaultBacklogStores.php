<?php

/**
 * The stores the vault backlog migration moves credential secrets between.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCP\IDBConnection;
use OCP\Security\ICredentialsManager;

/**
 * The Nextcloud vault the secrets leave, with the database that lists its rows,
 * and the Doriath store they move into, with the resolver that says whether it is active.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */
final class VaultBacklogStores {
	/**
	 * Constructor.
	 *
	 * @param CredentialStoreResolver $resolver Says whether Doriath is the active store.
	 * @param DoriathCredentialStore  $doriath  The store the secrets move into.
	 * @param ICredentialsManager     $vault    The Nextcloud vault the secrets move out of.
	 * @param IDBConnection           $db       Lists the vault rows (the vault has no list call).
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
	 */
	public function __construct(
		public readonly CredentialStoreResolver $resolver,
		public readonly DoriathCredentialStore $doriath,
		public readonly ICredentialsManager $vault,
		public readonly IDBConnection $db,
	) {
	}//end __construct()
}//end class
