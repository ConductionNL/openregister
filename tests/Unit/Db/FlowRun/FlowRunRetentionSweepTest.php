<?php

/**
 * Deleting runs by age or by flow: only terminal runs by age, never every run for an empty flow id, and the deleted uuids answered.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\FlowRun
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use DateTime;
use OCA\OpenRegister\Db\FlowRun\FlowRunRetentionSweep;

final class FlowRunRetentionSweepTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A connection whose builders record every call and serve these rows per query.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows Rows per executeQuery().
	 *
	 * @return IDBConnection The connection.
	 */
	private function db(array $rows): IDBConnection {
		$this->queryLog   = [];
		$this->queuedRows = $rows;
		$db = $this->createMock(IDBConnection::class);
		$db->method("getQueryBuilder")->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return $db;
	}//end db()

	/**
	 * The sweep over a recording connection.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows Rows per executeQuery().
	 *
	 * @return FlowRunRetentionSweep
	 */
	private function sweep(array $rows): FlowRunRetentionSweep {
		return new FlowRunRetentionSweep(db: $this->db($rows), table: 'openregister_flow_runs');
	}//end sweep()

	public function testAgeSweepSelectsTerminalRunsOfOneFlowAndDeletesExactlyThose(): void {
		$deleted = $this->sweep([[['uuid' => 'a'], ['uuid' => 'b']]])->terminalOlderThan(new DateTime('2026-01-01'), 'f1');

		$this->assertSame(['a', 'b'], $deleted);
		$this->assertContains('#1 where(lt(updated, :p1, NULL))', $this->queryLog);
		$this->assertContains('#1 param :p2 = ["completed","stopped","dead_letter","failed"], 102', $this->queryLog);
		$this->assertContains('#1 andWhere(eq(flow_id, :p3, NULL))', $this->queryLog);
		$this->assertContains('#2 delete(openregister_flow_runs, NULL)', $this->queryLog);
		$this->assertContains('#2 param :p4 = ["a","b"], 102', $this->queryLog);
		$this->assertContains('#2 executeStatement()', $this->queryLog);
	}

	public function testAnEmptyFlowIdSweepsEveryFlow(): void {
		$this->sweep([[['uuid' => 'a']]])->terminalOlderThan(new DateTime('2026-01-01'), '');

		$this->assertEmpty(preg_grep('/flow_id/', $this->queryLog));
	}

	public function testNothingSelectedDeletesNothing(): void {
		$this->assertSame([], $this->sweep([[]])->terminalOlderThan(new DateTime('2026-01-01')));
		$this->assertEmpty(preg_grep('/delete|executeStatement/', $this->queryLog));
	}

	public function testExcludedFlowsAreLeftOut(): void {
		$deleted = $this->sweep([[['uuid' => 'c']]])->terminalOlderThanExcluding(new DateTime('2026-01-01'), ['f1', 'f2']);

		$this->assertSame(['c'], $deleted);
		$this->assertContains('#1 param :p3 = ["f1","f2"], 102', $this->queryLog);
		$this->assertContains('#1 andWhere(notIn(flow_id, :p3, NULL))', $this->queryLog);
	}

	public function testNoExclusionsAddNoCondition(): void {
		$this->sweep([[['uuid' => 'c']]])->terminalOlderThanExcluding(new DateTime('2026-01-01'), []);

		$this->assertEmpty(preg_grep('/notIn/', $this->queryLog));
	}

	public function testByFlowDeletesEveryRunOfThatFlowWhateverItsStatus(): void {
		$deleted = $this->sweep([[['uuid' => 'x'], ['uuid' => 'y']]])->byFlow('f9');

		$this->assertSame(['x', 'y'], $deleted);
		$this->assertContains('#1 where(eq(flow_id, :p1, NULL))', $this->queryLog);
		$this->assertEmpty(preg_grep('/status/', $this->queryLog));
		$this->assertContains('#2 executeStatement()', $this->queryLog);
	}

	public function testByFlowWithAnEmptyIdNeverQueries(): void {
		$this->assertSame([], $this->sweep([])->byFlow(''));
		$this->assertSame([], $this->queryLog);
	}
}//end class
