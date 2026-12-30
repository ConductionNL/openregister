<?php

/**
 * StateHistoryMapper's candidate read and its two deletes, run on a migrated in-memory SQLite table.
 *
 * The 'ever was' filter reads each object that once held a value once; an
 * object's intervals go when the object goes; retention prunes only closed
 * intervals of one object that ended at or before the horizon.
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
use OCA\OpenRegister\Db\StateHistoryMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\StateHistoryMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class StateHistoryMapperQueriesTest extends TestCase {

	private const TABLE = 'openregister_state_history';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var StateHistoryMapper
	 */
	private StateHistoryMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);
		$this->mapper   = new StateHistoryMapper($this->database->idbConnection());

		$rows = [
			[1, 'obj-1', 'status', 'nieuw', '2026-11-01 09:00:00', '2026-11-03 09:00:00'],
			[2, 'obj-1', 'status', 'in_behandeling', '2026-11-03 09:00:00', '2026-11-20 09:00:00'],
			[3, 'obj-1', 'status', 'nieuw', '2026-11-20 09:00:00', null],
			[4, 'obj-2', 'status', 'nieuw', '2026-11-02 09:00:00', '2026-11-10 09:00:00'],
			[5, 'obj-2', 'fase', 'nieuw', '2026-11-02 09:00:00', null],
			[6, 'obj-3', 'status', 'afgerond', '2026-11-05 09:00:00', null],
			[7, 'obj-2', 'status', 'afgerond', '2026-11-10 09:00:00', null],
		];
		foreach ($rows as [$id, $object, $property, $value, $entered, $left]) {
			$this->database->insert(
				self::TABLE,
				['id' => $id, 'object_uuid' => $object, 'property' => $property, 'value' => $value, 'entered_at' => $entered, 'left_at' => $left]
			);
		}
	}//end setUp()

	private function ids(): array {
		return array_map('intval', $this->database->connection()->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' ORDER BY id'));
	}//end ids()

	public function testEverAtReadsEachObjectThatOnceHeldTheValueOnce(): void {
		$uuids = $this->mapper->findObjectUuidsEverAt('status', 'nieuw');
		sort($uuids);

		$this->assertSame(['obj-1', 'obj-2'], $uuids, 'obj-1 held it twice and is read once; obj-3 never held it');
	}//end testEverAtReadsEachObjectThatOnceHeldTheValueOnce()

	public function testEverAtMatchesTheProperty(): void {
		$this->assertSame(['obj-2'], $this->mapper->findObjectUuidsEverAt('fase', 'nieuw'));
		$this->assertSame([], $this->mapper->findObjectUuidsEverAt('status', 'gesloten'));
	}//end testEverAtMatchesTheProperty()

	public function testDeleteForObjectRemovesEveryIntervalOfThatObject(): void {
		$this->assertSame(3, $this->mapper->deleteForObject('obj-2'));

		$this->assertSame([1, 2, 3, 6], $this->ids());
		$this->assertSame(0, $this->mapper->deleteForObject('obj-2'));
	}//end testDeleteForObjectRemovesEveryIntervalOfThatObject()

	public function testPruneRemovesClosedIntervalsOfThatObjectEndedAtOrBeforeTheHorizon(): void {
		$pruned = $this->mapper->pruneClosedIntervalsBefore('obj-1', new DateTime('2026-11-20 09:00:00'));

		$this->assertSame(2, $pruned, 'both closed intervals, the second ending exactly at the horizon');
		$this->assertSame([3, 4, 5, 6, 7], $this->ids(), 'the open interval and other objects stay');
	}//end testPruneRemovesClosedIntervalsOfThatObjectEndedAtOrBeforeTheHorizon()

	public function testPruneKeepsIntervalsThatEndedAfterTheHorizon(): void {
		$this->assertSame(1, $this->mapper->pruneClosedIntervalsBefore('obj-1', new DateTime('2026-11-10 00:00:00')));

		$this->assertSame([2, 3, 4, 5, 6, 7], $this->ids());
	}//end testPruneKeepsIntervalsThatEndedAfterTheHorizon()
}//end class
