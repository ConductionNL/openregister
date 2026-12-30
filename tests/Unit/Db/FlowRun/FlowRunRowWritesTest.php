<?php

/**
 * The single-statement run writes: heartbeat only while running, subjects only, version pin of active runs, prune of terminal runs.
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

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunConditions;
use OCA\OpenRegister\Db\FlowRun\FlowRunRowWrites;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * FlowRunRowWrites writes exactly the rows and columns it names.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
#[CoversClass(FlowRunRowWrites::class)]
#[UsesClass(FlowRunConditions::class)]
#[UsesClass(FlowRun::class)]
final class FlowRunRowWritesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The writes over a recording connection whose statements affect this many rows.
	 *
	 * @param int $affected The rows each statement affects.
	 *
	 * @return FlowRunRowWrites The writes.
	 */
	private function writes(int $affected=1): FlowRunRowWrites {
		$this->queryLog     = [];
		$this->affectedRows = $affected;
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new FlowRunRowWrites(db: $db, table: 'openregister_flow_runs', conditions: new FlowRunConditions());
	}//end writes()

	/**
	 * A beat moves `updated` of a running run only, and says whether one was touched.
	 *
	 * @return void
	 */
	public function testTouchMovesOnlyARunningRun(): void {
		$this->assertTrue(condition: $this->writes()->touch(uuid: 'u1', when: new DateTime('2026-01-01')));
		$this->assertContains(needle: '#1 update(openregister_flow_runs, NULL)', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 set(updated, :p1)', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p2 = u1, 2', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p3 = running, 2', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 andWhere(eq(status, :p3, NULL))', haystack: $this->queryLog);

		$this->assertFalse(condition: $this->writes(affected: 0)->touch(uuid: 'u1', when: new DateTime('2026-01-01')));
	}//end testTouchMovesOnlyARunningRun()

	/**
	 * An empty uuid touches nothing and never queries.
	 *
	 * @return void
	 */
	public function testAnEmptyUuidNeverQueries(): void {
		$this->assertFalse(condition: $this->writes()->touch(uuid: '', when: new DateTime('2026-01-01')));
		$this->assertSame(expected: [], actual: $this->queryLog);
	}//end testAnEmptyUuidNeverQueries()

	/**
	 * Only the subjects column of the run's own row is written, as JSON; no subjects write null.
	 *
	 * @return void
	 */
	public function testWriteSubjectsWritesOnlyThatColumn(): void {
		$run = new FlowRun();
		$run->setId(7);
		$run->setSubjects(['object' => 'abc']);

		$this->assertTrue(condition: $this->writes()->writeSubjects(run: $run));
		$this->assertContains(needle: '#1 param :p1 = {"object":"abc"}, 2', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 set(subjects, :p1)', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p2 = 7, 1', haystack: $this->queryLog);
		$this->assertCount(expectedCount: 1, haystack: preg_grep('/ set\(/', $this->queryLog));

		$bare = new FlowRun();
		$bare->setId(8);
		$this->writes()->writeSubjects(run: $bare);
		$this->assertNotEmpty(actual: preg_grep('/ param :p[0-9]+ = NULL, 2$/', $this->queryLog), message: 'no subjects write null');
	}//end testWriteSubjectsWritesOnlyThatColumn()

	/**
	 * Pruning deletes terminal runs last touched before the moment, and answers the count.
	 *
	 * @return void
	 */
	public function testPruneDeletesOnlyOldTerminalRuns(): void {
		$this->assertSame(expected: 4, actual: $this->writes(affected: 4)->pruneBefore(before: new DateTime('2026-01-01')));
		$this->assertContains(needle: '#1 delete(openregister_flow_runs, NULL)', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p1 = ["completed","stopped","dead_letter","failed"], 102', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 andWhere(lt(updated, :p2, NULL))', haystack: $this->queryLog);
	}//end testPruneDeletesOnlyOldTerminalRuns()

	/**
	 * Pinning sets the version on the flow's active runs that have none.
	 *
	 * @return void
	 */
	public function testPinTouchesOnlyUnversionedActiveRunsOfTheFlow(): void {
		$this->assertSame(expected: 2, actual: $this->writes(affected: 2)->pinUnversionedActive(flowUuid: 'f1', version: 3));
		$this->assertContains(needle: '#1 param :p1 = 3, 1', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 set(flow_version, :p1)', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 where(eq(flow_id, :p2, NULL))', haystack: $this->queryLog);
		$this->assertNotEmpty(actual: preg_grep('/isNull\(flow_version/', $this->queryLog));
		$this->assertNotEmpty(actual: preg_grep('/in\(status, :p3/', $this->queryLog));
	}//end testPinTouchesOnlyUnversionedActiveRunsOfTheFlow()
}//end class
