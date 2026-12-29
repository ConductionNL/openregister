<?php

/**
 * Tests for CredentialRecords: a credential's provider, and forgetting a credential.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialRecords;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialRecords::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class CredentialRecordsTest extends TestCase {
	private const UUID = '11111111-1111-1111-1111-111111111111';

	public function testProviderOfReadsTheCredentialsProvider(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['provider' => 'github']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($entity);

		$this->assertSame('github', (new CredentialRecords(objectService: $objects, store: $this->createMock(CredentialStore::class)))->providerOf(credentialId: self::UUID));
	}//end testProviderOfReadsTheCredentialsProvider()

	public function testProviderOfIsNullForAnUnknownCredentialOrProvider(): void {
		$missing = $this->createMock(ObjectOperationsInterface::class);
		$missing->method('find')->willThrowException(new RuntimeException('gone'));
		$this->assertNull((new CredentialRecords(objectService: $missing, store: $this->createMock(CredentialStore::class)))->providerOf(credentialId: self::UUID));

		$entity = new ObjectEntity();
		$entity->setObject(['provider' => 42]);
		$odd = $this->createMock(ObjectOperationsInterface::class);
		$odd->method('find')->willReturn($entity);
		$this->assertNull((new CredentialRecords(objectService: $odd, store: $this->createMock(CredentialStore::class)))->providerOf(credentialId: self::UUID));
	}//end testProviderOfIsNullForAnUnknownCredentialOrProvider()

	public function testForgetRemovesTheObjectAndTheSecret(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('deleteObject');
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('delete')->with(self::UUID, 'organisation');

		(new CredentialRecords(objectService: $objects, store: $store))->forget(credentialId: self::UUID, scope: 'organisation');
	}//end testForgetRemovesTheObjectAndTheSecret()

	public function testForgetTriesBothAndNamesEveryFailure(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('deleteObject')->willThrowException(new RuntimeException('db'));
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->once())->method('delete')->willThrowException(new RuntimeException('vault'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Could not remove the credential object and the stored secret of credential '.self::UUID);

		(new CredentialRecords(objectService: $objects, store: $store))->forget(credentialId: self::UUID, scope: 'personal');
	}//end testForgetTriesBothAndNamesEveryFailure()
}//end class
