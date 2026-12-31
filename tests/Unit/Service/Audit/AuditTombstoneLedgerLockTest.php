<?php

/**
 * AuditTombstoneLedger: what happens around the lock — nothing to record, an
 * adoption that another process finished first, and a lock never granted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedger;
use OCA\OpenRegister\Service\Audit\TombstoneEntryLinks;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Audit\AuditTombstoneLedger::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TombstoneEntryLinks::class)]
class AuditTombstoneLedgerLockTest extends TestCase {

	private IDBConnection&MockObject $db;

	private ILockingProvider&MockObject $locks;

	private IAppConfig&MockObject $appConfig;

	/**
	 * Fresh doubles; the database is never to be asked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db        = $this->createMock(IDBConnection::class);
		$this->locks     = $this->createMock(ILockingProvider::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->db->expects($this->never())->method('getQueryBuilder');
	}//end setUp()

	/**
	 * The ledger under test.
	 *
	 * @return AuditTombstoneLedger The ledger.
	 */
	private function ledger(): AuditTombstoneLedger {
		return new AuditTombstoneLedger($this->db, $this->locks, $this->appConfig);
	}//end ledger()

	/**
	 * Recording nothing takes no lock.
	 *
	 * @return void
	 */
	public function testRecordingNothingTakesNoLock(): void {
		$this->locks->expects($this->never())->method('acquireLock');

		$this->assertSame(0, $this->ledger()->record([], 'purge'));
	}//end testRecordingNothingTakesNoLock()

	/**
	 * Hashes that are all empty are dropped under the lock, which is released.
	 *
	 * @return void
	 */
	public function testOnlyEmptyHashesRecordNothingAndReleaseTheLock(): void {
		$this->locks->expects($this->once())->method('acquireLock');
		$this->locks->expects($this->once())->method('releaseLock');

		$this->assertSame(0, $this->ledger()->record([4 => '', 5 => ''], 'purge'));
	}//end testOnlyEmptyHashesRecordNothingAndReleaseTheLock()

	/**
	 * An adoption another process finished while this one waited for the lock adopts nothing.
	 *
	 * @return void
	 */
	public function testAnAdoptionFinishedWhileWaitingAdoptsNothing(): void {
		$this->appConfig->method('getValueString')->willReturnOnConsecutiveCalls('', '2026-12-01T00:00:00Z');
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->locks->expects($this->once())->method('acquireLock');
		$this->locks->expects($this->once())->method('releaseLock');

		$this->assertSame(0, $this->ledger()->adopt());
	}//end testAnAdoptionFinishedWhileWaitingAdoptsNothing()

	/**
	 * A lock that is never granted refuses the record after every attempt.
	 *
	 * @return void
	 */
	public function testALockNeverGrantedRefusesTheRecord(): void {
		$this->locks->expects($this->exactly(20))->method('acquireLock')->willThrowException(new LockedException('audit-tombstones'));
		$this->locks->expects($this->never())->method('releaseLock');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The audit tombstone ledger is locked; the purge was not recorded.');

		$this->ledger()->record([4 => 'abc'], 'purge');
	}//end testALockNeverGrantedRefusesTheRecord()

	/**
	 * A purge date the driver returns as a date object is written as seconds-precision text.
	 *
	 * @return void
	 */
	public function testADateObjectIsWrittenAsText(): void {
		$links = new TombstoneEntryLinks();
		$row = ['audit_hash' => 'abc', 'audit_id' => 4, 'reason' => 'purge'];

		$this->assertSame('2026-12-10 09:08:07', $links->entryOf(row: $row + ['purged_at' => new DateTimeImmutable('2026-12-10 09:08:07.123456')])['purgedAt']);
		$this->assertSame('2026-12-10 09:08:07', $links->entryOf(row: $row + ['purged_at' => '2026-12-10 09:08:07.123456'])['purgedAt']);
	}//end testADateObjectIsWrittenAsText()
}//end class
