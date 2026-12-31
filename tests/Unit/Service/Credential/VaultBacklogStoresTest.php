<?php

/**
 * Unit tests for VaultBacklogStores: the stores the vault backlog migration moves secrets between.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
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

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialStoreResolver;
use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\VaultBacklogStores;
use OCP\IDBConnection;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands each store back as it was given.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */
#[CoversClass(VaultBacklogStores::class)]
final class VaultBacklogStoresTest extends TestCase {

	/**
	 * Each store is the one given, not a copy.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsEachStore(): void {
		$resolver = $this->createMock(CredentialStoreResolver::class);
		$doriath  = $this->createMock(DoriathCredentialStore::class);
		$vault    = $this->createMock(ICredentialsManager::class);
		$db       = $this->createMock(IDBConnection::class);

		$stores = new VaultBacklogStores(resolver: $resolver, doriath: $doriath, vault: $vault, db: $db);

		$this->assertSame($resolver, $stores->resolver);
		$this->assertSame($doriath, $stores->doriath);
		$this->assertSame($vault, $stores->vault);
		$this->assertSame($db, $stores->db);
	}//end testTheBundleKeepsEachStore()
}//end class
