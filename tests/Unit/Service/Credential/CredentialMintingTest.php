<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CredentialMinting on its own: the object it saves, where, the secret it stores, and
 * the rollback when the vault write fails.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Service\Credential\CredentialMinting;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialMinting::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\CredentialTokenSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenExchanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OutsideCustody::class)]
final class CredentialMintingTest extends TestCase {

	private $objects;

	private $store;

	private $logger;

	private ?array $saved = null;

	private ?ObjectSaveOptions $saveOptions = null;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->store = $this->createMock(CredentialStore::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$this->saved = $object;
				$this->saveOptions = $options;
				$entity = new ObjectEntity();
				$entity->setUuid('minted');
				return $entity;
			}
		);
	}

	public function testAnOrganisationMintSavesInTheGivenTargetAndStoresTheTrimmedSecret(): void {
		$this->store->expects($this->once())->method('put')->with('minted', 'hunter2', 'organisation');

		$entity = $this->minting()->mint(
			new CredentialMint(name: ' Team key ', provider: 'github', owner: 'alice', metadata: ['kind' => 'secret', 'secret' => 'leak']),
			new CredentialMintOptions(allowedApps: ['a' => 'openconnector'], secret: " hunter2\n", scope: 'organisation', organisation: ' org-1 ')
		);

		$this->assertSame('minted', $entity->getUuid());
		$this->assertSame('credentials', $this->saveOptions->target->register);
		$this->assertSame('credential', $this->saveOptions->target->schema);
		$this->assertSame('Team key', $this->saved['name']);
		$this->assertSame(['openconnector'], $this->saved['allowedApps']);
		$this->assertSame('secret', $this->saved['kind']);
		$this->assertArrayNotHasKey('secret', $this->saved, 'Metadata outside the allow-list is dropped.');
		$this->assertSame('organisation', $this->saved['scope']);
		$this->assertSame('org-1', $this->saved['organisation']);
	}

	public function testAWhitespaceSecretMintsMetadataOnly(): void {
		$this->store->expects($this->never())->method('put');

		$this->minting()->mint(
			new CredentialMint(name: 'Key', provider: 'github', owner: 'alice'),
			new CredentialMintOptions(secret: "  \n")
		);

		$this->assertArrayNotHasKey('scope', $this->saved);
	}

	public function testAnOrganisationMintWithoutAnOrganisationIsRefusedBeforeSaving(): void {
		$this->objects->expects($this->never())->method('saveObject');
		$this->expectException(InvalidArgumentException::class);

		$this->minting()->mint(
			new CredentialMint(name: 'Key', provider: 'github', owner: 'alice'),
			new CredentialMintOptions(secret: 'x', scope: 'organisation')
		);
	}

	public function testAFailedVaultWriteRemovesTheSavedObjectAndRethrows(): void {
		$failure = new RuntimeException('vault down');
		$this->store->method('put')->willThrowException($failure);
		$this->objects->expects($this->once())->method('deleteObject')->with(
			$this->callback(static fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'minted' && $deletion->target->register === 'credentials'),
			false
		);

		try {
			$this->minting()->mint(new CredentialMint(name: 'Key', provider: 'github', owner: 'alice'), new CredentialMintOptions(secret: 'x'));
			$this->fail('The vault failure must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame($failure, $e);
		}
	}

	private function minting(): CredentialMinting {
		return new CredentialMinting(
			sources: new CredentialSources(objectService: $this->objects, credentialStore: $this->store, catalogue: $this->createMock(ProviderCatalogue::class)),
			outbound: new CredentialOutbound(clientService: $this->createMock(IClientService::class), logger: $this->logger),
			register: 'credentials',
			schema: 'credential'
		);
	}
}
