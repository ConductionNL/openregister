<?php

/**
 * The outcome and progress of a run read without its heavy columns: the stored log or context is read only when the run lacks it.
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
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunStoredColumns;

final class FlowRunStoredColumnsTest extends TestCase {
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
	 * A run with this id and status.
	 *
	 * @param string $status The status.
	 *
	 * @return FlowRun
	 */
	private static function runOf(string $status): FlowRun {
		$run = new FlowRun();
		$run->setId(7);
		$run->setStatus($status);

		return $run;
	}//end runOf()

	public function testAStoppedRunReadWithoutItsLogReadsTheStoredLog(): void {
		$log     = json_encode([['status' => FlowRun::STATUS_STOPPED, 'step' => 'end']]);
		$columns = new FlowRunStoredColumns(db: $this->db([[['log' => $log]]]), table: 'openregister_flow_runs');
		$run     = self::runOf(FlowRun::STATUS_STOPPED);

		// A stop without a veto in the stored log is a completed run.
		$this->assertSame(FlowRun::STATUS_COMPLETED, $columns->outcomeOf($run));
		$this->assertContains('#1 select(log)', $this->queryLog);
		$this->assertContains('#1 param :p1 = 7, 1', $this->queryLog);
		$this->assertNull($run->getLog(), 'the caller\'s run is not changed');
	}

	public function testAStoppedRunWhoseLogIsUnreadableStaysStopped(): void {
		$columns = new FlowRunStoredColumns(db: $this->db([[['log' => 'not json']]]), table: 'openregister_flow_runs');

		$this->assertSame(FlowRun::STATUS_STOPPED, $columns->outcomeOf(self::runOf(FlowRun::STATUS_STOPPED)));
	}

	public function testAnyOtherRunAnswersItsOwnOutcomeWithoutAQuery(): void {
		$columns = new FlowRunStoredColumns(db: $this->db([]), table: 'openregister_flow_runs');

		$this->assertSame('failed', $columns->outcomeOf(self::runOf(FlowRun::STATUS_FAILED)));
		$this->assertSame([], $this->queryLog);
	}

	public function testASuspendedRunReadWithoutContextReadsTheStoredProgress(): void {
		$context = [FlowRun::RESUME_STATE_KEY => [
			'loop' => [FlowRun::PROGRESS_KEY => ['done' => 3, 'total' => 10]],
			'wait' => ['other' => true],
		]];
		$columns = new FlowRunStoredColumns(db: $this->db([[['context' => json_encode($context)]]]), table: 'openregister_flow_runs');

		$this->assertSame(['loop' => ['done' => 3, 'total' => 10]], $columns->progressOf(self::runOf(FlowRun::STATUS_SUSPENDED)));
		$this->assertContains('#1 select(context)', $this->queryLog);
	}

	public function testASuspendedRunWithItsContextDoesNotQuery(): void {
		$columns = new FlowRunStoredColumns(db: $this->db([]), table: 'openregister_flow_runs');
		$run     = self::runOf(FlowRun::STATUS_SUSPENDED);
		$run->setContext([FlowRun::RESUME_STATE_KEY => ['s' => [FlowRun::PROGRESS_KEY => ['n' => 1]]]]);

		$this->assertSame(['s' => ['n' => 1]], $columns->progressOf($run));
		$this->assertSame([], $this->queryLog);
	}

	public function testARunThatIsNotSuspendedHasNoProgress(): void {
		$columns = new FlowRunStoredColumns(db: $this->db([]), table: 'openregister_flow_runs');

		$this->assertNull($columns->progressOf(self::runOf(FlowRun::STATUS_RUNNING)));
		$this->assertSame([], $this->queryLog);
	}
}//end class
