<?php

/**
 * Unit tests for AuditSealStore and AuditChainProofs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCA\OpenRegister\Service\AuditChainKey;
use OCA\OpenRegister\Service\AuditChainProofs;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\AuditSealStore;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The seal store and the chain proofs reach AuditHashService through their value objects.
 */
class AuditHashCollaboratorsTest extends TestCase {
	/**
	 * Each collaborator keeps its own field, and the proofs default to none.
	 *
	 * @return void
	 */
	public function testEachCollaboratorKeepsItsOwnField(): void {
		$locks  = $this->createMock(ILockingProvider::class);
		$config = $this->createMock(IAppConfig::class);
		$key    = $this->createMock(AuditChainKey::class);
		$ledger = $this->createMock(AuditTombstoneLedgerInterface::class);

		$store  = new AuditSealStore(locks: $locks, appConfig: $config);
		$proofs = new AuditChainProofs(chainKey: $key, tombstoneLedger: $ledger);

		$this->assertSame([$locks, $config], [$store->locks, $store->appConfig]);
		$this->assertSame([$key, $ledger], [$proofs->chainKey, $proofs->tombstoneLedger]);
		$this->assertSame([null, null], [(new AuditChainProofs())->chainKey, (new AuditChainProofs())->tombstoneLedger]);
	}//end testEachCollaboratorKeepsItsOwnField()

	/**
	 * A keyed row is hashed with the proofs' chain key; without proofs it gets a plain digest.
	 *
	 * @return void
	 */
	public function testTheProofsChainKeyHashesAKeyedRow(): void {
		$key = $this->createMock(AuditChainKey::class);
		$key->method('isKeyed')->willReturn(true);
		$key->method('hmac')->willReturnCallback(static fn (string $data): string => 'keyed:'.hash('sha256', $data));

		$row = new AuditTrail();
		$row->setId(7);
		$row->setUuid('00000000-0000-4000-8000-000000000007');

		$keyed = $this->service(proofs: new AuditChainProofs(chainKey: $key))->computeHash(entry: $row, previousHash: 'prev');
		$plain = $this->service(proofs: new AuditChainProofs())->computeHash(entry: $row, previousHash: 'prev');

		$this->assertStringStartsWith('keyed:', $keyed);
		$this->assertSame(substr($keyed, 6), $plain);
	}//end testTheProofsChainKeyHashesAKeyedRow()

	/**
	 * A service with the given proofs.
	 *
	 * @param AuditChainProofs $proofs The chain key and tombstone ledger.
	 *
	 * @return AuditHashService
	 */
	private function service(AuditChainProofs $proofs): AuditHashService {
		return new AuditHashService(
			db: $this->createMock(IDBConnection::class),
			seal: new AuditSealStore(locks: $this->createMock(ILockingProvider::class), appConfig: $this->createMock(IAppConfig::class)),
			logger: new NullLogger(),
			proofs: $proofs
		);
	}//end service()
}//end class
