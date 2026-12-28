<?php

/**
 * Unit tests for moving old audit rows to the archive.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Audit\AuditArchiveMover;
use OCA\OpenRegister\Service\Audit\AuditArchiveStore;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rows older than `audit.archiveAfter` move in batches; the newest row stays live.
 */
#[CoversClass(AuditArchiveMover::class)]
final class AuditArchiveMoverTest extends TestCase {

	/**
	 * Without the setting nothing is read or moved.
	 *
	 * @return void
	 */
	public function testWithoutTheSettingNothingMoves(): void {
		$store = $this->createMock(AuditArchiveStore::class);
		$store->expects($this->never())->method('move');

		$this->assertSame(expected: 0, actual: $this->mover(store: $store, setting: '')->run(now: new DateTimeImmutable()));
	}//end testWithoutTheSettingNothingMoves()

	/**
	 * An unreadable setting counts as off.
	 *
	 * @return void
	 */
	public function testAnUnreadableSettingCountsAsOff(): void {
		$store = $this->createMock(AuditArchiveStore::class);

		$this->assertNull($this->mover(store: $store, setting: 'two years')->archiveAfter());
	}//end testAnUnreadableSettingCountsAsOff()

	/**
	 * A zero-length age, which a settings save refuses, also counts as off when set another way.
	 *
	 * @return void
	 */
	public function testAZeroLengthSettingCountsAsOff(): void {
		$store = $this->createMock(AuditArchiveStore::class);
		$store->expects($this->never())->method('move');

		$mover = $this->mover(store: $store, setting: 'P0D');

		$this->assertNull(actual: $mover->archiveAfter());
		$this->assertSame(expected: 0, actual: $mover->run(now: new \DateTimeImmutable('2026-12-28')));
	}//end testAZeroLengthSettingCountsAsOff()

	/**
	 * Archive old entries for performance: rows before the cutoff and below the newest id move, batch by batch.
	 *
	 * @return void
	 */
	public function testArchiveOldEntriesForPerformance(): void {
		$now = new DateTimeImmutable('2026-12-28T12:00:00+00:00');
		$store = $this->createMock(AuditArchiveStore::class);
		$store->method('newestLiveId')->willReturn(900);
		$store->expects($this->exactly(3))->method('rowsCreatedBefore')
			->with(
				$this->equalTo(new DateTimeImmutable('2024-12-28T12:00:00+00:00')),
				900,
				AuditArchiveMover::BATCH_SIZE
			)
			->willReturnOnConsecutiveCalls([['id' => 1], ['id' => 2]], [['id' => 3]], []);
		$moved = [];
		$store->method('move')->willReturnCallback(
			static function (array $rows) use (&$moved): void {
				$moved = array_merge($moved, array_column($rows, 'id'));
			}
		);

		$count = $this->mover(store: $store, setting: 'P2Y')->run(now: $now);

		$this->assertSame(expected: 3, actual: $count);
		$this->assertSame(expected: [1, 2, 3], actual: $moved);
	}//end testArchiveOldEntriesForPerformance()

	/**
	 * Rows at or above the oldest unsealed row stay live: the seal sweep rewrites from there.
	 *
	 * @return void
	 */
	public function testNothingFromTheOldestUnsealedRowOnMoves(): void {
		$store = $this->createMock(AuditArchiveStore::class);
		$store->method('newestLiveId')->willReturn(900);
		$store->method('earliestUnsealedLiveId')->willReturn(40);
		$store->expects($this->once())->method('rowsCreatedBefore')
			->with($this->anything(), 40, AuditArchiveMover::BATCH_SIZE)
			->willReturn([]);
		$store->expects($this->never())->method('move');

		$this->assertSame(expected: 0, actual: $this->mover(store: $store, setting: 'P2Y')->run(now: new DateTimeImmutable()));
	}//end testNothingFromTheOldestUnsealedRowOnMoves()

	/**
	 * An unsealed row above the newest id cannot exist, but the lower bound still wins.
	 *
	 * @return void
	 */
	public function testTheNewestIdBoundsTheMoveWhenItIsLower(): void {
		$store = $this->createMock(AuditArchiveStore::class);
		$store->method('newestLiveId')->willReturn(30);
		$store->method('earliestUnsealedLiveId')->willReturn(900);
		$store->expects($this->once())->method('rowsCreatedBefore')
			->with($this->anything(), 30, AuditArchiveMover::BATCH_SIZE)
			->willReturn([]);

		$this->assertSame(expected: 0, actual: $this->mover(store: $store, setting: 'P2Y')->run(now: new DateTimeImmutable()));
	}//end testTheNewestIdBoundsTheMoveWhenItIsLower()

	/**
	 * A run stops after its batch limit, leaving the rest for the next run.
	 *
	 * @return void
	 */
	public function testARunStopsAtItsBatchLimit(): void {
		$store = $this->createMock(AuditArchiveStore::class);
		$store->method('newestLiveId')->willReturn(900);
		$store->method('rowsCreatedBefore')->willReturn([['id' => 1]]);
		$store->expects($this->exactly(2))->method('move');

		$this->assertSame(expected: 2, actual: $this->mover(store: $store, setting: 'P2Y')->run(now: new DateTimeImmutable(), maxBatches: 2));
	}//end testARunStopsAtItsBatchLimit()

	/**
	 * An empty trail moves nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyTrailMovesNothing(): void {
		$store = $this->createMock(AuditArchiveStore::class);
		$store->method('newestLiveId')->willReturn(null);
		$store->expects($this->never())->method('rowsCreatedBefore');

		$this->assertSame(expected: 0, actual: $this->mover(store: $store, setting: 'P2Y')->run(now: new DateTimeImmutable()));
	}//end testAnEmptyTrailMovesNothing()

	/**
	 * A mover reading the given setting.
	 *
	 * @param AuditArchiveStore $store   The store.
	 * @param string            $setting The stored `audit.archiveAfter`.
	 *
	 * @return AuditArchiveMover
	 */
	private function mover(AuditArchiveStore $store, string $setting): AuditArchiveMover {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($setting);

		return new AuditArchiveMover(store: $store, appConfig: $config);
	}//end mover()
}//end class
