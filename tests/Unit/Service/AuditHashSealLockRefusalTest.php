<?php

/**
 * Operations that need the audit seal lock refuse, without touching the chain, when they cannot take it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCA\OpenRegister\Service\AuditChainKey;
use OCA\OpenRegister\Service\AuditHashService;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Re-seal and keyed-chain start refuse on a held lock; a held lock is never re-taken; untombstoned rows need no ledger lookup.
 */
#[CoversClass(\OCA\OpenRegister\Service\AuditHashService::class)]
class AuditHashSealLockRefusalTest extends TestCase {

	/**
	 * A service whose lock is always held by someone else, recently.
	 *
	 * @param AuditChainKey|null                 $key    The chain key.
	 * @param AuditTombstoneLedgerInterface|null $ledger The tombstone ledger.
	 * @param IDBConnection|null                 $db     The connection.
	 *
	 * @return AuditHashService
	 */
	private function service(?AuditChainKey $key = null, ?AuditTombstoneLedgerInterface $ledger = null, ?IDBConnection $db = null): AuditHashService {
		$locks = $this->createMock(ILockingProvider::class);
		$locks->method('acquireLock')->willThrowException(new LockedException('audit-seal'));
		$locks->expects($this->never())->method('releaseLock');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturn(time());

		$db ??= $this->createMock(IDBConnection::class);

		return new AuditHashService($db, new \OCA\OpenRegister\Service\AuditSealStore($locks, $config), $this->createMock(LoggerInterface::class), new \OCA\OpenRegister\Service\AuditChainProofs($key, $ledger));
	}//end service()

	/**
	 * Re-sealing from a non-row id is refused before anything else.
	 *
	 * @return void
	 */
	public function testResealFromANonRowIdIsRefused(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Cannot re-seal the audit chain from row 0: it is not a row id.');
		$this->service(db: $db)->resealFrom(0);
	}//end testResealFromANonRowIdIsRefused()

	/**
	 * Re-sealing without the lock is refused and reads nothing.
	 *
	 * @return void
	 */
	public function testResealWithoutTheLockIsRefused(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The audit seal lock is unavailable; the chain was not re-sealed from row 7.');
		$this->service(db: $db)->resealFrom(7);
	}//end testResealWithoutTheLockIsRefused()

	/**
	 * Starting the keyed chain without the lock is refused.
	 *
	 * @return void
	 */
	public function testStartingTheKeyedChainWithoutTheLockIsRefused(): void {
		$key = $this->createMock(AuditChainKey::class);
		$key->method('keyedFrom')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The audit seal lock is unavailable; the keyed chain was not started.');
		$this->service(key: $key)->startKeyedChain();
	}//end testStartingTheKeyedChainWithoutTheLockIsRefused()

	/**
	 * A lock this service already holds is refused at once, without asking the provider.
	 *
	 * @return void
	 */
	public function testAHeldLockIsNotTakenAgain(): void {
		$locks = $this->createMock(ILockingProvider::class);
		$locks->expects($this->never())->method('acquireLock');
		$service = new AuditHashService(
			$this->createMock(IDBConnection::class),
			new \OCA\OpenRegister\Service\AuditSealStore($locks, $this->createMock(IAppConfig::class)),
			$this->createMock(LoggerInterface::class)
		);
		(new ReflectionProperty(AuditHashService::class, 'holdsSealLock'))->setValue($service, true);

		self::assertFalse((new ReflectionMethod(AuditHashService::class, 'acquireSealLock'))->invoke($service));
	}//end testAHeldLockIsNotTakenAgain()

	/**
	 * Rows without a tombstone need no ledger lookup.
	 *
	 * @return void
	 */
	public function testRowsWithoutTombstonesNeedNoLedgerLookup(): void {
		$ledger = $this->createMock(AuditTombstoneLedgerInterface::class);
		$ledger->method('isAdopted')->willReturn(true);
		$ledger->expects($this->never())->method('entriesFor');

		$service = $this->service(ledger: $ledger);
		$entries = (new ReflectionMethod(AuditHashService::class, 'ledgerEntriesFor'))->invoke($service, [['id' => 1, 'purged_at' => null], ['id' => 2]]);

		self::assertSame([], $entries);
	}//end testRowsWithoutTombstonesNeedNoLedgerLookup()
}//end class
