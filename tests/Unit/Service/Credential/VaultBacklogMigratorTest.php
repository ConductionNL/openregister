<?php

/**
 * VaultBacklogMigratorTest: the eager vault to Doriath sweep (#4010).
 *
 * Pins: a never-opened personal secret moves with no session when its vault row
 * sits under the credential's owner; an organisation secret moves from the
 * system identity; a row under the wrong user, for a missing credential, or for
 * a Doriath row that does not decrypt stays; a secret Doriath already holds is
 * never overwritten and its vault residue is cleared; a failed write keeps the
 * vault row; nothing runs while Doriath is not the active store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialStoreResolver;
use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialObjects;
use OCA\OpenRegister\Service\Credential\VaultBacklogMigrator;
use OCP\IDBConnection;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class VaultBacklogMigratorTest extends TestCase {
	private const UUID = '11111111-1111-1111-1111-111111111111';

	private const KEY = VaultBacklogMigrator::KEY_PREFIX . self::UUID;

	private const SECRET = 'YOUR_API_KEY_HERE';

	private CredentialStoreResolver&MockObject $resolver;

	private DoriathCredentialStore&MockObject $doriath;

	private ICredentialsManager&MockObject $vault;

	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		$this->resolver = $this->createMock(CredentialStoreResolver::class);
		$this->resolver->method('isDoriathEligible')->willReturn(true);
		$this->doriath = $this->createMock(DoriathCredentialStore::class);
		$this->vault   = $this->createMock(ICredentialsManager::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}

	public function testANeverOpenedPersonalSecretMovesUnderItsOwner(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->doriath->method('holds')->willReturn(false);
		$this->vault->method('retrieve')->with('alice', self::KEY)->willReturn(self::SECRET);
		$this->doriath->expects($this->once())->method('put')->with(self::UUID, self::SECRET, 'personal');
		$this->vault->expects($this->once())->method('delete')->with('alice', self::KEY);

		$this->assertSame(['migrated' => 1, 'cleared' => 0, 'kept' => 0], $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate());
	}

	public function testAnOrganisationSecretMovesFromTheSystemIdentity(): void {
		$this->credential(owner: 'alice', scope: 'organisation');
		$this->doriath->method('holds')->willReturn(false);
		$this->vault->method('retrieve')->with('', self::KEY)->willReturn(self::SECRET);
		$this->doriath->expects($this->once())->method('put')->with(self::UUID, self::SECRET, 'organisation');
		$this->vault->expects($this->once())->method('delete')->with('', self::KEY);

		$this->assertSame(1, $this->migrator([['owner' => '', 'identifier' => self::KEY]])->migrate()['migrated']);
	}

	public function testAnUnknownScopeMovesAsPersonalUnderItsOwner(): void {
		$this->credential(owner: 'alice', scope: 'team');
		$this->doriath->method('holds')->willReturn(false);
		$this->vault->method('retrieve')->with('alice', self::KEY)->willReturn(self::SECRET);
		$this->doriath->expects($this->once())->method('put')->with(self::UUID, self::SECRET, 'personal');

		$this->assertSame(1, $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate()['migrated']);
	}

	public function testARowUnderAnotherUserStays(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->doriath->expects($this->never())->method('put');
		$this->vault->expects($this->never())->method('retrieve');
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(['migrated' => 0, 'cleared' => 0, 'kept' => 1], $this->migrator([['owner' => 'mallory', 'identifier' => self::KEY]])->migrate());
	}

	public function testAPersonalCredentialUnderTheSystemIdentityStays(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(1, $this->migrator([['owner' => '', 'identifier' => self::KEY]])->migrate()['kept']);
	}

	public function testAnOrganisationCredentialUnderAUserStays(): void {
		$this->credential(owner: 'alice', scope: 'organisation');
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(1, $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate()['kept']);
	}

	public function testARowWhoseCredentialIsGoneStays(): void {
		$this->objects->method('find')->willReturn(null);
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(1, $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate()['kept']);
	}

	public function testDoriathIsNeverOverwrittenAndTheResidueIsCleared(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->doriath->method('holds')->willReturn(true);
		$this->doriath->expects($this->never())->method('put');
		$this->vault->expects($this->never())->method('retrieve');
		$this->vault->expects($this->once())->method('delete')->with('alice', self::KEY);

		$this->assertSame(['migrated' => 0, 'cleared' => 1, 'kept' => 0], $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate());
	}

	public function testAnUnreadableDoriathRowKeepsTheVaultRow(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->doriath->method('holds')->willReturn(null);
		$this->doriath->expects($this->never())->method('put');
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(1, $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate()['kept']);
	}

	public function testAFailedWriteKeepsTheVaultRow(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->doriath->method('holds')->willReturn(false);
		$this->vault->method('retrieve')->willReturn(self::SECRET);
		$this->doriath->method('put')->willThrowException(new RuntimeException('Doriath said no'));
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(1, $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate()['kept']);
	}

	public function testAnEmptyVaultValueStays(): void {
		$this->credential(owner: 'alice', scope: null);
		$this->doriath->method('holds')->willReturn(false);
		$this->vault->method('retrieve')->willReturn(null);
		$this->doriath->expects($this->never())->method('put');
		$this->vault->expects($this->never())->method('delete');

		$this->assertSame(1, $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate()['kept']);
	}

	public function testNothingRunsWhileDoriathIsNotTheStore(): void {
		$resolver = $this->createMock(CredentialStoreResolver::class);
		$resolver->method('isDoriathEligible')->willReturn(false);
		$this->resolver = $resolver;
		$this->objects->expects($this->never())->method('find');

		$this->assertSame(['migrated' => 0, 'cleared' => 0, 'kept' => 0], $this->migrator([['owner' => 'alice', 'identifier' => self::KEY]])->migrate());
	}

	/**
	 * Let the object service return a credential with this owner and scope.
	 *
	 * @param string      $owner The credential's owner.
	 * @param string|null $scope The stored scope (null: absent, which means personal).
	 *
	 * @return void
	 */
	private function credential(string $owner, ?string $scope): void {
		$data = ['name' => 'Example'];
		if ($scope !== null) {
			$data['scope'] = $scope;
		}

		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setOwner($owner);
		$entity->setObject($data);
		$this->objects->method('find')->willReturn($entity);
	}

	/**
	 * A migrator whose vault listing is the given rows.
	 *
	 * @param list<array{owner: string, identifier: string}> $rows The vault rows.
	 *
	 * @return VaultBacklogMigrator The migrator under test.
	 */
	private function migrator(array $rows): VaultBacklogMigrator {
		return new class($this->resolver, $this->doriath, $this->vault, $this->createMock(IDBConnection::class), new OAuth2CredentialObjects($this->objects), $this->createMock(LoggerInterface::class), $rows) extends VaultBacklogMigrator {
			/**
			 * @param list<array{owner: string, identifier: string}> $rows
			 */
			public function __construct(
				CredentialStoreResolver $resolver,
				DoriathCredentialStore $doriath,
				ICredentialsManager $vault,
				IDBConnection $db,
				OAuth2CredentialObjects $credentials,
				LoggerInterface $logger,
				private readonly array $rows,
			) {
				parent::__construct($resolver, $doriath, $vault, $db, $credentials, $logger);
			}

			protected function vaultRows(int $limit): array {
				return $this->rows;
			}
		};
	}
}
