<?php

/**
 * Unit tests for InjectableSecretWriter: the locked, scoped write of an injectable secret and of its fields.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialFieldChanges;
use OCA\OpenRegister\Service\Credential\CredentialFieldConflictException;
use OCA\OpenRegister\Service\Credential\CredentialLock;
use OCA\OpenRegister\Service\Credential\CredentialSlot;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretWriter;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretWriter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Writes of one credential's secret, serialised by the credential lock.
 */
final class InjectableSecretWriterTest extends TestCase {

	/**
	 * The lock.
	 *
	 * @var CredentialLock&MockObject
	 */
	private CredentialLock $lock;

	/**
	 * A plain store, which cannot write into an owner's vault.
	 *
	 * @var CredentialStore&MockObject
	 */
	private CredentialStore $store;

	/**
	 * Mocks for the lock and the store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->lock  = $this->createMock(CredentialLock::class);
		$this->store = $this->createMock(CredentialStore::class);
	}//end setUp()

	/**
	 * The writer over the given store.
	 *
	 * @param CredentialStore $store The secret store.
	 *
	 * @return InjectableSecretWriter
	 */
	private function writerOver(CredentialStore $store): InjectableSecretWriter {
		return new InjectableSecretWriter(store: $store, lock: $this->lock);
	}//end writerOver()

	/**
	 * An empty secret is refused before the lock is taken.
	 *
	 * @return void
	 */
	public function testAnEmptySecretIsRefusedWithoutLocking(): void {
		$this->lock->expects($this->never())->method('acquire');
		$this->store->expects($this->never())->method('put');

		$this->expectException(CredentialAccessDeniedException::class);
		$this->writerOver($this->store)->write(uuid: 'u1', secret: "  \n", scope: 'organisation', owner: '');
	}//end testAnEmptySecretIsRefusedWithoutLocking()

	/**
	 * A lock held elsewhere refuses the write and stores nothing.
	 *
	 * @return void
	 */
	public function testAHeldLockRefusesTheWrite(): void {
		$this->lock->method('acquire')->willReturn(false);
		$this->lock->expects($this->never())->method('release');
		$this->store->expects($this->never())->method('put');

		$this->expectException(CredentialAccessDeniedException::class);
		$this->writerOver($this->store)->write(uuid: 'u1', secret: 's', scope: 'organisation', owner: '');
	}//end testAHeldLockRefusesTheWrite()

	/**
	 * An organisation secret is stored trimmed under its scope, and the lock is released.
	 *
	 * @return void
	 */
	public function testAnOrganisationSecretIsStoredTrimmedAndTheLockReleased(): void {
		$this->lock->method('acquire')->willReturn(true);
		$this->lock->expects($this->once())->method('release')->with('u1');
		$this->store->expects($this->once())->method('put')->with('u1', 's3cret', 'organisation');

		$this->writerOver($this->store)->write(uuid: 'u1', secret: ' s3cret ', scope: 'organisation', owner: '');
	}//end testAnOrganisationSecretIsStoredTrimmedAndTheLockReleased()

	/**
	 * A personal secret with no owner is refused, and the lock is still released.
	 *
	 * @return void
	 */
	public function testAPersonalSecretWithoutOwnerIsRefusedAndTheLockReleased(): void {
		$this->lock->method('acquire')->willReturn(true);
		$this->lock->expects($this->once())->method('release')->with('u1');
		$this->store->expects($this->never())->method('put');

		$this->expectException(CredentialAccessDeniedException::class);
		$this->writerOver($this->store)->write(uuid: 'u1', secret: 's', scope: 'personal', owner: ' ');
	}//end testAPersonalSecretWithoutOwnerIsRefusedAndTheLockReleased()

	/**
	 * A store that can write into an owner's vault gets the personal secret there.
	 *
	 * @return void
	 */
	public function testAPersonalSecretGoesToTheOwnersVaultWhenTheStoreCanWriteThere(): void {
		$store = $this->createMockForIntersectionOfInterfaces([CredentialStore::class, OwnerVaultSecretWriter::class]);
		$this->lock->method('acquire')->willReturn(true);
		$store->expects($this->once())->method('putForOwner')->with('u1', 's', 'alice');
		$store->expects($this->never())->method('put');

		$this->writerOver($store)->write(uuid: 'u1', secret: 's', scope: 'personal', owner: 'alice');
	}//end testAPersonalSecretGoesToTheOwnersVaultWhenTheStoreCanWriteThere()

	/**
	 * A plain store gets the personal secret under the personal scope.
	 *
	 * @return void
	 */
	public function testAPersonalSecretFallsBackToThePlainStore(): void {
		$this->lock->method('acquire')->willReturn(true);
		$this->store->expects($this->once())->method('put')->with('u1', 's', 'personal');

		$this->writerOver($this->store)->write(uuid: 'u1', secret: 's', scope: 'personal', owner: 'alice');
	}//end testAPersonalSecretFallsBackToThePlainStore()

	/**
	 * Field updates merge into the current document and return the new version.
	 *
	 * @return void
	 */
	public function testUpdateFieldsStoresTheMergedDocumentAndReturnsItsVersion(): void {
		$this->lock->method('acquire')->willReturn(true);
		$this->lock->expects($this->once())->method('release')->with('u1');
		$changes = new CredentialFieldChanges(set: ['url' => 'https://x.example'], unset: ['login']);
		$current = '{"login":"bob","key":"k"}';
		$expected = '{"key":"k","url":"https://x.example"}';
		$this->store->expects($this->once())->method('put')->with('u1', $expected, 'organisation');

		$version = $this->writerOver($this->store)->updateFields(
			slot: new CredentialSlot(uuid: 'u1', scope: 'organisation', owner: ''),
			changes: $changes,
			read: static fn (): string => $current
		);

		$this->assertSame($changes->versionOf(document: $expected), $version);
	}//end testUpdateFieldsStoresTheMergedDocumentAndReturnsItsVersion()

	/**
	 * A stale expected version is a conflict and stores nothing.
	 *
	 * @return void
	 */
	public function testUpdateFieldsRefusesAStaleVersion(): void {
		$this->lock->method('acquire')->willReturn(true);
		$this->lock->expects($this->once())->method('release')->with('u1');
		$this->store->expects($this->never())->method('put');
		$changes = new CredentialFieldChanges(set: ['url' => 'https://x.example'], expectedVersion: 'not-the-current-version');

		$this->expectException(CredentialFieldConflictException::class);
		$this->writerOver($this->store)->updateFields(
			slot: new CredentialSlot(uuid: 'u1', scope: 'organisation', owner: ''),
			changes: $changes,
			read: static fn (): string => '{"key":"k"}'
		);
	}//end testUpdateFieldsRefusesAStaleVersion()

	/**
	 * A lock that stays held after waiting is a conflict, and the document is never read.
	 *
	 * @return void
	 */
	public function testUpdateFieldsWaitsOnceThenReportsAConflict(): void {
		$this->lock->expects($this->exactly(2))->method('acquire')->willReturn(false);
		$this->lock->expects($this->once())->method('waitForRelease')->with('u1');
		$this->lock->expects($this->never())->method('release');
		$changes = new CredentialFieldChanges(set: ['url' => 'https://x.example']);

		$this->expectException(CredentialFieldConflictException::class);
		$this->writerOver($this->store)->updateFields(
			slot: new CredentialSlot(uuid: 'u1', scope: 'organisation', owner: ''),
			changes: $changes,
			read: function (): string {
				$this->fail('The document must not be read without the lock.');
			}
		);
	}//end testUpdateFieldsWaitsOnceThenReportsAConflict()
}//end class
