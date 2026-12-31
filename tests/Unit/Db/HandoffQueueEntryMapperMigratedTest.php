<?php

/**
 * The hand-off queue mapper against the table the app's migrations create.
 *
 * The golden test pins the query shape on a mocked query builder, which accepts
 * any column name. This test runs the readers as SQL against the migrated
 * `openregister_handoff_queue` table: only parked entries come back, oldest first,
 * narrowed by target kind or source object, and capped by the limit.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the
 * other MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\HandoffQueueEntryMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\HandoffQueueEntryMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\HandoffQueueEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class HandoffQueueEntryMapperMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private HandoffQueueEntryMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase($this, ['openregister_handoff_queue']);
		$this->mapper   = new HandoffQueueEntryMapper(db: $this->database->idbConnection());

		// Stored out of age order; one executed and one cancelled entry never come back.
		$rows = [
			['handoff_id' => 'h-3', 'source_object_uuid' => 'obj-a', 'target_kind' => 'kind:case', 'status' => HandoffQueueEntry::STATUS_PARKED, 'created' => '2026-12-03 09:00:00'],
			['handoff_id' => 'h-1', 'source_object_uuid' => 'obj-a', 'target_kind' => 'kind:task', 'status' => HandoffQueueEntry::STATUS_PARKED, 'created' => '2026-12-01 09:00:00'],
			['handoff_id' => 'h-2', 'source_object_uuid' => 'obj-b', 'target_kind' => 'kind:case', 'status' => HandoffQueueEntry::STATUS_PARKED, 'created' => '2026-12-02 09:00:00'],
			['handoff_id' => 'h-x', 'source_object_uuid' => 'obj-a', 'target_kind' => 'kind:case', 'status' => HandoffQueueEntry::STATUS_EXECUTED, 'created' => '2026-11-30 09:00:00'],
			['handoff_id' => 'h-y', 'source_object_uuid' => 'obj-b', 'target_kind' => 'kind:case', 'status' => HandoffQueueEntry::STATUS_CANCELLED, 'created' => '2026-11-29 09:00:00'],
		];
		foreach ($rows as $row) {
			$this->database->insert(
				'openregister_handoff_queue',
				$row + [
					'source_register' => 1,
					'source_schema'   => 2,
					'requesting_user' => 'ines',
					'correlation_id'  => 'corr-' . $row['handoff_id'],
					'attempt'         => 0,
				]
			);
		}
	}//end setUp()

	/**
	 * The hand-off ids of the given entries, in the order they came back.
	 *
	 * @param HandoffQueueEntry[] $entries The entries.
	 *
	 * @return string[]
	 */
	private static function ids(array $entries): array {
		return array_map(static fn (HandoffQueueEntry $entry): string => $entry->getHandoffId(), $entries);
	}//end ids()

	/**
	 * Only parked entries come back, oldest first.
	 *
	 * @return void
	 */
	public function testFindParkedReturnsParkedEntriesOldestFirst(): void {
		$this->assertSame(['h-1', 'h-2', 'h-3'], self::ids($this->mapper->findParked()));
	}//end testFindParkedReturnsParkedEntriesOldestFirst()

	/**
	 * The limit caps the parked entries to the oldest ones.
	 *
	 * @return void
	 */
	public function testFindParkedHonoursTheLimit(): void {
		$this->assertSame(['h-1', 'h-2'], self::ids($this->mapper->findParked(limit: 2)));
	}//end testFindParkedHonoursTheLimit()

	/**
	 * Parked entries of one target kind, oldest first.
	 *
	 * @return void
	 */
	public function testFindParkedByKindNarrowsToTheKind(): void {
		$this->assertSame(['h-2', 'h-3'], self::ids($this->mapper->findParkedByKind(kindUri: 'kind:case')));
		$this->assertSame([], $this->mapper->findParkedByKind(kindUri: 'kind:none'));
	}//end testFindParkedByKindNarrowsToTheKind()

	/**
	 * Parked entries of one source object, oldest first.
	 *
	 * @return void
	 */
	public function testFindParkedForObjectNarrowsToTheObject(): void {
		$this->assertSame(['h-1', 'h-3'], self::ids($this->mapper->findParkedForObject(sourceObjectUuid: 'obj-a')));
		$this->assertSame(['h-2'], self::ids($this->mapper->findParkedForObject(sourceObjectUuid: 'obj-b')));
	}//end testFindParkedForObjectNarrowsToTheObject()

	/**
	 * One entry is found by its id.
	 *
	 * @return void
	 */
	public function testFindReadsOneEntryById(): void {
		$first = $this->mapper->findParked(limit: 1)[0];

		$this->assertSame('h-1', $this->mapper->find(id: $first->getId())->getHandoffId());
	}//end testFindReadsOneEntryById()
}//end class
