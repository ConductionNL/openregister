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
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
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

	/**
	 * A serialised credential object.
	 *
	 * @param string      $id       The id.
	 * @param string      $owner    The owner.
	 * @param string      $provider The provider.
	 * @param string      $created  The creation time.
	 * @param string|null $scope    The scope, absent for a personal credential.
	 *
	 * @return array<string, mixed>
	 */
	private static function credential(string $id, string $owner, string $provider, string $created, ?string $scope=null): array {
		$data = ['provider' => $provider, '@self' => ['id' => $id, 'owner' => $owner, 'created' => $created]];
		if ($scope !== null) {
			$data['scope'] = $scope;
		}

		return $data;
	}//end credential()

	/**
	 * Records over a listing that must be asked for the user's github credentials.
	 *
	 * @param array<int, mixed> $objects The listing.
	 *
	 * @return CredentialRecords
	 */
	private function recordsOver(array $objects): CredentialRecords {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $config): bool => ($config['filters'] ?? null) === ['provider' => 'github'] && isset($config['register'], $config['schema']) === true),
			false,
			false
		)->willReturn($objects);

		return new CredentialRecords(objectService: $service, store: $this->createMock(CredentialStore::class));
	}//end recordsOver()

	public function testPersonalCredentialForAnswersTheUsersOwnCredential(): void {
		$own     = new class (self::credential('c-own', 'alice', 'github', '2026-03-01')) implements \JsonSerializable {
			public function __construct(private readonly array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};
		$records = $this->recordsOver([
			self::credential('c-bob', 'bob', 'github', '2026-01-01'),
			self::credential('c-org', 'alice', 'github', '2026-01-01', 'organisation'),
			$own,
		]);

		$this->assertSame('c-own', $records->personalCredentialFor(uid: 'alice', provider: 'github'));
	}//end testPersonalCredentialForAnswersTheUsersOwnCredential()

	public function testPersonalCredentialForIsNullWithoutAnOwnCredential(): void {
		$records = $this->recordsOver([
			self::credential('c-bob', 'bob', 'github', '2026-01-01'),
			self::credential('c-other', 'alice', 'gitlab', '2026-01-01'),
			self::credential('c-org', 'alice', 'github', '2026-01-01', 'organisation'),
			'not an object',
		]);

		$this->assertNull($records->personalCredentialFor(uid: 'alice', provider: 'github'));
	}//end testPersonalCredentialForIsNullWithoutAnOwnCredential()

	public function testPersonalCredentialForAnswersTheOldestOfSeveral(): void {
		$records = $this->recordsOver([
			self::credential('c-new', 'alice', 'github', '2026-06-01T10:00:00+00:00'),
			self::credential('c-old', 'alice', 'github', '2026-02-01T10:00:00+00:00', 'personal'),
		]);

		$this->assertSame('c-old', $records->personalCredentialFor(uid: 'alice', provider: 'github'));
	}//end testPersonalCredentialForAnswersTheOldestOfSeveral()

	public function testPersonalCredentialForIsNullWhenTheListingFailsOrTheInputIsEmpty(): void {
		$failing = $this->createMock(ObjectOperationsInterface::class);
		$failing->method('findAll')->willThrowException(new RuntimeException('down'));
		$records = new CredentialRecords(objectService: $failing, store: $this->createMock(CredentialStore::class));
		$this->assertNull($records->personalCredentialFor(uid: 'alice', provider: 'github'));

		$unused = $this->createMock(ObjectOperationsInterface::class);
		$unused->expects($this->never())->method('findAll');
		$empty = new CredentialRecords(objectService: $unused, store: $this->createMock(CredentialStore::class));
		$this->assertNull($empty->personalCredentialFor(uid: '', provider: 'github'));
		$this->assertNull($empty->personalCredentialFor(uid: 'alice', provider: ''));
	}//end testPersonalCredentialForIsNullWhenTheListingFailsOrTheInputIsEmpty()
}//end class
