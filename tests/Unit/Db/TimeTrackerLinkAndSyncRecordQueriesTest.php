<?php

/**
 * TimeTrackerLinkMapper's list and entry delete, SyncRecordMapper's external-id
 * read and tombstone pass, on migrated in-memory SQLite tables.
 *
 * An entry id may name a client, a task or a time entry, and only that
 * object's links go. A source's latest record per external id is the one a
 * pass judges: unseen ones are tombstoned once, seen ones are revived.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SyncRecordMapper;
use OCA\OpenRegister\Db\SyncRecordTombstones;
use OCA\OpenRegister\Db\TombstoneMoment;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Db\TimeTrackerLinkMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TimeTrackerLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SyncRecordMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\SyncRecordTombstones::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\TimeTrackerLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\TombstoneMoment::class)]
final class TimeTrackerLinkAndSyncRecordQueriesTest extends TestCase {

	private const LINKS = 'openregister_timetracker_links';

	private const RECORDS = 'openregister_sync_records';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::LINKS, self::RECORDS]);
	}//end setUp()

	private function links(): TimeTrackerLinkMapper {
		$rows = [
			[1, 'obj-1', 'c-7', null, null],
			[2, 'obj-1', null, 't-7', null],
			[3, 'obj-1', null, null, 'e-8'],
			[4, 'obj-2', 'c-7', null, null],
			[5, 'obj-1', null, null, 'c-7'],
		];
		foreach ($rows as [$id, $object, $client, $task, $time]) {
			$this->database->insert(
				self::LINKS,
				['id' => $id, 'object_uuid' => $object, 'client_id' => $client, 'task_id' => $task, 'time_id' => $time, 'entry_type' => 'client']
			);
		}

		return new TimeTrackerLinkMapper($this->database->idbConnection());
	}//end links()

	private function linkIds(array $links): array {
		return array_map(static fn (TimeTrackerLink $link): int => (int) $link->getId(), $links);
	}//end linkIds()

	public function testLinksAreListedInIdOrderForOneObjectOrAll(): void {
		$mapper = $this->links();

		$this->assertSame([1, 2, 3, 4, 5], $this->linkIds($mapper->findAll()));
		$this->assertSame([4], $this->linkIds($mapper->findAll('obj-2')));
		$this->assertSame([], $mapper->findAll('obj-9'));
	}//end testLinksAreListedInIdOrderForOneObjectOrAll()

	public function testAnEntryIdRemovesThatObjectsLinksInAnyOfTheThreeIdColumns(): void {
		$mapper = $this->links();

		$this->assertSame(2, $mapper->deleteByObjectAndEntryId('obj-1', 'c-7'), 'as client (1) and as time entry (5)');
		$this->assertSame([2, 3, 4], $this->linkIds($mapper->findAll()), 'obj-2 keeps its own c-7 link');
		$this->assertSame(1, $mapper->deleteByObjectAndEntryId('obj-1', 't-7'));
		$this->assertSame(0, $mapper->deleteByObjectAndEntryId('obj-2', 'e-8'));
	}//end testAnEntryIdRemovesThatObjectsLinksInAnyOfTheThreeIdColumns()

	private function records(array $rows): SyncRecordMapper {
		foreach ($rows as [$id, $source, $external, $tombstoned]) {
			$tombstonedAt = null;
			if ($tombstoned === true) {
				$tombstonedAt = '2026-11-01 00:00:00';
			}

			$this->database->insert(
				self::RECORDS,
				[
					'id'            => $id,
					'uuid'          => 'r-' . $id,
					'source_id'     => $source,
					'execution_id'  => 'x',
					'external_id'   => $external,
					'status'        => 'synced',
					'tombstoned'    => (int) $tombstoned,
					'tombstoned_at' => $tombstonedAt,
				]
			);
		}

		return new SyncRecordMapper($this->database->idbConnection());
	}//end records()

	private function tombstoned(): array {
		$rows = $this->database->connection()->fetchAllKeyValue('SELECT id, tombstoned FROM ' . self::RECORDS . ' ORDER BY id');

		return array_map('intval', $rows);
	}//end tombstoned()

	public function testAnExternalIdNamesTheSourcesNewestRecord(): void {
		$mapper = $this->records([[1, 3, 'ext-a', false], [2, 3, 'ext-a', false], [3, 4, 'ext-a', false], [4, 3, 'ext-b', false]]);

		$this->assertSame(2, $mapper->findByExternalId(3, 'ext-a')?->getId());
		$this->assertSame(3, $mapper->findByExternalId(4, 'ext-a')?->getId());
		$this->assertNull($mapper->findByExternalId(4, 'ext-b'));
	}//end testAnExternalIdNamesTheSourcesNewestRecord()

	public function testAPassTombstonesTheUnseenLatestRecordsAndRevivesTheSeenOnes(): void {
		$this->records(
			[
				[1, 3, 'ext-a', false],
				[2, 3, 'ext-a', false],
				[3, 3, 'ext-b', true],
				[4, 3, 'ext-c', false],
				[5, 3, 'ext-d', true],
				[6, 4, 'ext-z', false],
				[7, 3, null, false],
			]
		);

		$count = (new SyncRecordTombstones($this->database->idbConnection()))->markTombstones(new TombstoneMoment(3, new DateTime('2026-12-06')), ['ext-b' => true, 'ext-c' => true]);

		$this->assertSame(1, $count, 'only ext-a\'s latest record (2) is newly unseen; ext-d is already tombstoned');
		$this->assertSame([1 => 0, 2 => 1, 3 => 0, 4 => 0, 5 => 1, 6 => 0, 7 => 0], $this->tombstoned());
		$revivedAt = $this->database->connection()->fetchOne('SELECT tombstoned_at FROM ' . self::RECORDS . ' WHERE id = 3');
		$this->assertNull($revivedAt, 'a revived record loses its date');
		$this->assertNotNull($this->database->connection()->fetchOne('SELECT tombstoned_at FROM ' . self::RECORDS . ' WHERE id = 2'));
	}//end testAPassTombstonesTheUnseenLatestRecordsAndRevivesTheSeenOnes()
}//end class
