<?php

/**
 * Unit tests for CredentialOperations: the broker's secret writes, minting and records.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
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

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialMinting;
use OCA\OpenRegister\Service\Credential\CredentialOperations;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialRecords;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretWrites;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The operations are built from the broker's own sources and outbound services.
 */
class CredentialOperationsTest extends TestCase {

	/**
	 * Operations over mocked sources and outbound services.
	 *
	 * @return CredentialOperations
	 */
	private function operations(): CredentialOperations {
		$sources = new CredentialSources(
			objectService: $this->createMock(ObjectService::class),
			credentialStore: $this->createMock(CredentialStore::class),
			catalogue: $this->createMock(ProviderCatalogue::class)
		);
		$outbound = new CredentialOutbound(
			clientService: $this->createMock(IClientService::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		return new CredentialOperations(sources: $sources, outbound: $outbound);
	}//end operations()

	/**
	 * Each factory answers a fresh collaborator of its own kind.
	 *
	 * @return void
	 */
	public function testFactoriesBuildTheirCollaborators(): void {
		$operations = $this->operations();

		$this->assertInstanceOf(InjectableSecretWrites::class, $operations->writes());
		$this->assertInstanceOf(CredentialMinting::class, $operations->minting());
		$this->assertInstanceOf(CredentialRecords::class, $operations->records());
		$this->assertNotSame($operations->records(), $operations->records());
	}//end testFactoriesBuildTheirCollaborators()

	/**
	 * The slot is the one the secret writes compute: uuid, scope and owner of the credential.
	 *
	 * @return void
	 */
	public function testSlotOfMatchesTheSecretWrites(): void {
		$data = ['scope' => 'organisation', 'owner' => 'org-7'];

		$slot = $this->operations()->slotOf(uuid: 'cred-1', data: $data);

		$this->assertEquals(InjectableSecretWrites::slotOf(uuid: 'cred-1', data: $data), $slot);
		$this->assertSame('cred-1', $slot->uuid);
		$this->assertSame('organisation', $slot->scope);
		$this->assertSame('org-7', $slot->owner);
	}//end testSlotOfMatchesTheSecretWrites()

	/**
	 * A personal credential without an owner field falls back to the @self owner.
	 *
	 * @return void
	 */
	public function testSlotOfReadsTheSelfOwner(): void {
		$slot = $this->operations()->slotOf(uuid: 'cred-2', data: ['@self' => ['owner' => 'alice']]);

		$this->assertSame('personal', $slot->scope);
		$this->assertSame('alice', $slot->owner);
	}//end testSlotOfReadsTheSelfOwner()
}//end class
