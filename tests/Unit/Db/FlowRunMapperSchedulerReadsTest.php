<?php

/**
 * FlowRunMapper's scheduler reads, heartbeat and run count, on a migrated in-memory SQLite table.
 *
 * A message correlates to at most two suspended runs (two means ambiguous);
 * the resume sweep reads suspended runs whose moment has come, soonest
 * first; runs waiting for consent come oldest first; a heartbeat touches
 * only a running run; a flow's runs are counted.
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
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
final class FlowRunMapperSchedulerReadsTest extends TestCase {

	private const TABLE = 'openregister_flow_runs';

	/**
	 * The migrated in-memory database.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * The mapper under test.
	 *
	 * @var FlowRunMapper
	 */
	private FlowRunMapper $mapper;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [self::TABLE]);
		$this->mapper   = new FlowRunMapper($this->database->idbConnection());

		$rows = [
			[1, 'flow-a', 'suspended', 'order-1', '2026-12-05 10:00:00'],
			[2, 'flow-a', 'suspended', 'order-2', '2026-12-04 10:00:00'],
			[3, 'flow-a', 'running', 'order-1', null],
			[4, 'flow-b', 'suspended', 'order-1', null],
			[5, 'flow-b', 'awaiting_consent', null, null],
			[6, 'flow-a', 'suspended', 'order-1', '2026-12-09 10:00:00'],
			[7, 'flow-a', 'awaiting_consent', null, null],
			[8, 'flow-b', 'completed', null, '2026-12-01 10:00:00'],
		];
		foreach ($rows as [$id, $flow, $status, $correlation, $resume]) {
			$this->database->insert(
				self::TABLE,
				[
					'id'              => $id,
					'uuid'            => 'run-' . $id,
					'flow_id'         => $flow,
					'status'          => $status,
					'correlation_key' => $correlation,
					'resume_at'       => $resume,
					'updated'         => '2026-11-01 00:00:00',
				]
			);
		}
	}//end setUp()

	private static function ids(array $runs): array {
		return array_map(static fn (FlowRun $run): int => (int) $run->getId(), $runs);
	}//end ids()

	public function testACorrelationKeyReadsAtMostTwoSuspendedRunsOldestFirst(): void {
		// Running run 3 is not waiting; run 6 is past the second.
		$this->assertSame([1, 4], self::ids($this->mapper->findSuspendedByCorrelationKey('order-1')));
		$this->assertSame([2], self::ids($this->mapper->findSuspendedByCorrelationKey('order-2')));
		$this->assertSame([], $this->mapper->findSuspendedByCorrelationKey('order-9'));
	}//end testACorrelationKeyReadsAtMostTwoSuspendedRunsOldestFirst()

	public function testTheResumeSweepReadsSuspendedRunsWhoseMomentHasComeSoonestFirst(): void {
		$this->assertSame([2, 1], self::ids($this->mapper->findDue(new DateTime('2026-12-05 10:00:00'))));
		$this->assertSame([2], self::ids($this->mapper->findDue(new DateTime('2026-12-31'), 1)));
	}//end testTheResumeSweepReadsSuspendedRunsWhoseMomentHasComeSoonestFirst()

	public function testRunsAwaitingConsentComeOldestFirstWithinTheLimit(): void {
		$this->assertSame([5, 7], self::ids($this->mapper->findAwaitingConsent()));
		$this->assertSame([5], self::ids($this->mapper->findAwaitingConsent(1)));
	}//end testRunsAwaitingConsentComeOldestFirstWithinTheLimit()

	public function testAHeartbeatTouchesOnlyARunningRun(): void {
		$when = new DateTime('2026-12-06 12:00:00');

		$this->assertTrue($this->mapper->touch('run-3', $when));
		$this->assertFalse($this->mapper->touch('run-1', $when), 'a suspended run is not running');
		$this->assertFalse($this->mapper->touch('run-99', $when));
		$this->assertFalse($this->mapper->touch('', $when));

		$updated = $this->database->connection()->fetchAllKeyValue('SELECT id, updated FROM ' . self::TABLE . ' WHERE id IN (1, 3) ORDER BY id');
		$this->assertStringStartsWith('2026-11-01', (string) $updated[1]);
		$this->assertStringStartsWith('2026-12-06 12:00:00', (string) $updated[3]);
	}//end testAHeartbeatTouchesOnlyARunningRun()

	public function testAFlowsRunsAreCounted(): void {
		$this->assertSame(5, $this->mapper->countRunsForFlow('flow-a'));
		$this->assertSame(3, $this->mapper->countRunsForFlow('flow-b'));
		$this->assertSame(0, $this->mapper->countRunsForFlow('flow-z'));
		$this->assertSame(0, $this->mapper->countRunsForFlow('  '));
	}//end testAFlowsRunsAreCounted()
}//end class
