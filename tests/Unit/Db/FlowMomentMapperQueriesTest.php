<?php

/**
 * FlowMomentMapper's reads and writes, run on a migrated in-memory SQLite table.
 *
 * One moment per flow, node and object; the scheduler reads the unfired ones
 * that are due, oldest first, claims each one once, records the run it
 * started, and an object's moments go when the object goes.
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
use OCA\OpenRegister\Db\FlowMoment;
use OCA\OpenRegister\Db\FlowMomentKey;
use OCA\OpenRegister\Db\FlowMomentMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowMomentMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowMoment::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowMomentKey::class)]
final class FlowMomentMapperQueriesTest extends TestCase {

	private const TABLE = 'openregister_flow_moments';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var FlowMomentMapper
	 */
	private FlowMomentMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);
		$this->mapper   = new FlowMomentMapper($this->database->idbConnection());

		$rows = [
			[1, 'flow-a', 'remind', 'obj-1', '2026-12-01 09:00:00', null, null],
			[2, 'flow-a', 'remind', 'obj-2', '2026-11-30 09:00:00', null, null],
			[3, 'flow-a', 'escalate', 'obj-1', '2026-12-10 09:00:00', null, null],
			[4, 'flow-b', 'remind', 'obj-1', '2026-11-29 09:00:00', '2026-11-29 09:01:00', 'run-old'],
			[5, 'flow-a', 'remind', 'obj-3', '2026-12-05 12:00:00', null, null],
		];
		foreach ($rows as [$id, $flow, $node, $object, $due, $fired, $run]) {
			$this->database->insert(
				self::TABLE,
				[
					'id'          => $id,
					'flow_uuid'   => $flow,
					'node_id'     => $node,
					'object_uuid' => $object,
					'date_value'  => substr($due, 0, 10),
					'due_at'      => $due,
					'fired_at'    => $fired,
					'run_uuid'    => $run,
				]
			);
		}
	}//end setUp()

	private function row(int $id): array {
		return $this->database->connection()->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
	}//end row()

	public function testFindMomentMatchesFlowNodeAndObjectTogether(): void {
		$this->assertSame(3, $this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-a', nodeId: 'escalate'), 'obj-1')?->getId());
		$this->assertSame(4, $this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-b', nodeId: 'remind'), 'obj-1')?->getId());
		$this->assertNull($this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-b', nodeId: 'escalate'), 'obj-1'));
		$this->assertNull($this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-a', nodeId: 'remind'), 'obj-9'));
	}//end testFindMomentMatchesFlowNodeAndObjectTogether()

	public function testFindDueReadsUnfiredMomentsUpToNowOldestFirst(): void {
		$due = $this->mapper->findDue(new DateTime('2026-12-05 12:00:00'), 10);

		$ids = array_map(static fn (FlowMoment $m): int => $m->getId(), $due);
		$this->assertSame([2, 1, 5], $ids, 'fired (4) and future (3) moments stay out; the boundary is inclusive');
		$this->assertSame('obj-2', $due[0]->getObjectUuid());
	}//end testFindDueReadsUnfiredMomentsUpToNowOldestFirst()

	public function testFindDueStopsAtTheLimit(): void {
		$due = $this->mapper->findDue(new DateTime('2026-12-31'), 2);

		$this->assertSame([2, 1], array_map(static fn (FlowMoment $m): int => $m->getId(), $due));
	}//end testFindDueStopsAtTheLimit()

	public function testAMomentIsClaimedOnceAndMarkedSkippedWhenAsked(): void {
		$moment = $this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-a', nodeId: 'remind'), 'obj-1');

		$this->assertTrue($this->mapper->claimSkipped($moment, new DateTime('2026-12-05 12:00:00')));
		$this->assertFalse($this->mapper->claim($moment, new DateTime('2026-12-05 12:05:00')), 'a second claim finds it fired');

		$row = $this->row(1);
		$this->assertStringStartsWith('2026-12-05 12:00:00', (string) $row['fired_at']);
		$this->assertSame(1, (int) $row['skipped']);
		$this->assertNull($this->row(2)['fired_at'], 'only the claimed row changes');
	}//end testAMomentIsClaimedOnceAndMarkedSkippedWhenAsked()

	public function testAClaimWithoutSkipLeavesTheMomentNotSkipped(): void {
		$this->assertTrue($this->mapper->claim($this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-a', nodeId: 'remind'), 'obj-2'), new DateTime('2026-12-05')));

		$this->assertSame(0, (int) $this->row(2)['skipped']);
	}//end testAClaimWithoutSkipLeavesTheMomentNotSkipped()

	public function testRecordRunStoresTheRunOnThatMomentOnly(): void {
		$this->mapper->recordRun($this->mapper->findMoment(new FlowMomentKey(flowUuid: 'flow-a', nodeId: 'remind'), 'obj-1'), 'run-new');

		$this->assertSame('run-new', $this->row(1)['run_uuid']);
		$this->assertNull($this->row(3)['run_uuid']);
		$this->assertSame('run-old', $this->row(4)['run_uuid']);
	}//end testRecordRunStoresTheRunOnThatMomentOnly()

	public function testDeleteForObjectRemovesEveryMomentOfThatObjectAndCountsThem(): void {
		$this->assertSame(3, $this->mapper->deleteForObject('obj-1'));

		$left = $this->database->connection()->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' ORDER BY id');
		$this->assertSame([2, 5], array_map('intval', $left));
		$this->assertSame(0, $this->mapper->deleteForObject('obj-1'));
	}//end testDeleteForObjectRemovesEveryMomentOfThatObjectAndCountsThem()
}//end class
