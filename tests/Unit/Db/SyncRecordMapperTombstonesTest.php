<?php

/**
 * SyncRecordTombstones and SyncRecordMapper: tombstoning what a full sync no longer saw, and the reads around it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SyncRecordMapper;
use OCA\OpenRegister\Db\SyncRecordTombstones;
use OCA\OpenRegister\Db\TombstoneMoment;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * markTombstones(), objectUuidsTombstonedAt() and findByExternalId(); the other reads have their own tests.
 */
#[CoversClass(\OCA\OpenRegister\Db\SyncRecordMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SyncRecordTombstones::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\TombstoneMoment::class)]
final class SyncRecordMapperTombstonesTest extends TestCase {
	use RecordsQueries;

	public function testOnlyTheLatestRecordOfAnUnseenLiveIdIsTombstonedAndSeenOnesAreRevived(): void {
		$this->results[] = [
			['id' => 1, 'external_id' => 'e1', 'tombstoned' => 0],
			['id' => 2, 'external_id' => 'e2', 'tombstoned' => 1],
			['id' => 3, 'external_id' => 'e3', 'tombstoned' => 0],
			['id' => 4, 'external_id' => 'e4', 'tombstoned' => 1],
			['id' => 5, 'external_id' => 'e1', 'tombstoned' => 0],
			['id' => 6, 'external_id' => 'e5', 'tombstoned' => 0],
		];
		$at = new DateTime('2026-12-06');

		$count = (new SyncRecordTombstones($this->recordingDb()))->markTombstones(new TombstoneMoment(7, $at), ['e1' => true, 'e4' => true]);

		$this->assertSame(2, $count, 'e3 and e5: unseen and live; e2 was already gone');
		$this->assertSame(
			'select(id, external_id, tombstoned) from(openregister_sync_records) where(eq(source_id, :p0)) andWhere(isNotNull(external_id)) orderBy(id, ASC) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(
			'update(openregister_sync_records) set(tombstoned, :p1) set(tombstoned_at, :p2) where(in(id, :p3)) executeStatement()',
			$this->sql(1)
		);
		$this->assertSame([[3, 6], IQueryBuilder::PARAM_INT_ARRAY], $this->params[':p3']);
		$this->assertSame([true, IQueryBuilder::PARAM_BOOL], $this->params[':p1']);
		$this->assertSame(
			'update(openregister_sync_records) set(tombstoned, :p4) set(tombstoned_at, :p5) where(eq(source_id, :p6)) andWhere(eq(tombstoned, :p7)) andWhere(in(external_id, :p8)) executeStatement()',
			$this->sql(2)
		);
		$this->assertSame([false, IQueryBuilder::PARAM_BOOL], $this->params[':p4']);
		$this->assertSame([['e1', 'e4'], IQueryBuilder::PARAM_STR_ARRAY], $this->params[':p8']);
	}//end testOnlyTheLatestRecordOfAnUnseenLiveIdIsTombstonedAndSeenOnesAreRevived()

	public function testTheLatestRecordOfAnIdDecidesNotAnOlderOne(): void {
		$this->results[] = [
			['id' => 7, 'external_id' => 'e6', 'tombstoned' => 0],
			['id' => 8, 'external_id' => 'e6', 'tombstoned' => 1],
		];

		$this->assertSame(0, (new SyncRecordTombstones($this->recordingDb()))->markTombstones(new TombstoneMoment(7, new DateTime()), []), 'e6 is already gone in its latest record');
		$this->assertCount(1, $this->queries);
	}//end testTheLatestRecordOfAnIdDecidesNotAnOlderOne()

	public function testNothingToChangeSendsOnlyTheRead(): void {
		$this->results[] = [['id' => 1, 'external_id' => 'e1', 'tombstoned' => 1]];

		$this->assertSame(0, (new SyncRecordTombstones($this->recordingDb()))->markTombstones(new TombstoneMoment(7, new DateTime()), []));
		$this->assertCount(1, $this->queries);
	}//end testNothingToChangeSendsOnlyTheRead()

	public function testManyIdsAreTombstonedInChunksOf500(): void {
		$this->results[] = array_map(static fn (int $i): array => ['id' => $i, 'external_id' => 'e'.$i, 'tombstoned' => 0], range(1, 501));

		$this->assertSame(501, (new SyncRecordTombstones($this->recordingDb()))->markTombstones(new TombstoneMoment(7, new DateTime()), []));
		$this->assertCount(3, $this->queries, 'one read, two updates');
	}//end testManyIdsAreTombstonedInChunksOf500()

	public function testTheObjectsTombstonedAtAMomentSkipEmptyUuids(): void {
		$this->results[] = [['object_uuid' => 'o-1'], ['object_uuid' => ''], ['object_uuid' => 'o-2']];
		$at = new DateTime('2026-12-06');

		$this->assertSame(['o-1', 'o-2'], (new SyncRecordTombstones($this->recordingDb()))->objectUuidsTombstonedAt(new TombstoneMoment(7, $at)));
		$this->assertSame(
			'selectDistinct(object_uuid) from(openregister_sync_records) where(eq(source_id, :p0)) andWhere(eq(tombstoned, :p1)) andWhere(eq(tombstoned_at, :p2)) andWhere(isNotNull(object_uuid)) executeQuery()',
			$this->sql()
		);
		$this->assertSame([$at, IQueryBuilder::PARAM_DATE], $this->params[':p2']);
	}//end testTheObjectsTombstonedAtAMomentSkipEmptyUuids()

	public function testAnExternalIdsLatestRecordOrNone(): void {
		$this->results[] = [['id' => 9], ['id' => 2]];
		$this->results[] = [];
		$mapper = new SyncRecordMapper($this->recordingDb());

		$this->assertSame(9, $mapper->findByExternalId(7, 'e1')?->getId());
		$this->assertNull($mapper->findByExternalId(7, 'e2'));
		$this->assertSame(
			'select(*) from(openregister_sync_records) where(eq(source_id, :p0)) andWhere(eq(external_id, :p1)) orderBy(id, DESC) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
	}//end testAnExternalIdsLatestRecordOrNone()
}//end class
