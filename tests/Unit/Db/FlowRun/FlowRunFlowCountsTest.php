<?php

/**
 * The per-flow reads behind a flow summary: counts since a moment and each flow's newest run id, scoped to the viewer.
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
use OCA\OpenRegister\Db\FlowRun\FlowRunConditions;
use OCA\OpenRegister\Db\FlowRun\FlowRunFlowCounts;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCA\OpenRegister\Db\FlowActivityWindow;

final class FlowRunFlowCountsTest extends TestCase {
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
	 * The counts over a recording connection, with a scoping step that records the viewer it got.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows    Rows per executeQuery().
	 * @param array<int, FlowRunViewer>                    $scoped  Receives each viewer scoped to.
	 *
	 * @return FlowRunFlowCounts
	 */
	private function counts(array $rows, array &$scoped): FlowRunFlowCounts {
		$conditions = $this->createMock(FlowRunConditions::class);
		$conditions->method('scopeToVisible')->willReturnCallback(
			function (IQueryBuilder $qb, FlowRunViewer $viewer) use (&$scoped): void {
				$scoped[] = $viewer;
				$this->queryLog[] = 'scoped';
			}
		);

		return new FlowRunFlowCounts(db: $this->db($rows), table: 'openregister_flow_runs', conditions: $conditions);
	}//end counts()

	public function testCountsAreKeyedByFlowAndScopedBeforeTheyRun(): void {
		$scoped = [];
		$viewer = new FlowRunViewer(requesterUid: 'alice', ownedFlowIds: []);
		$counts = $this->counts([[['flow_id' => 'f1', 'total' => '4'], ['flow_id' => 'f2', 'total' => 1]]], $scoped)
			->countSince(new FlowActivityWindow(flowIds: ['f1', 'f2', 'f3'], since: new DateTime('2026-12-01')), $viewer);

		$this->assertSame(['f1' => 4, 'f2' => 1], $counts);
		$this->assertSame([$viewer], $scoped);
		$this->assertContains('#1 andWhere(gte(created, :p2, NULL))', $this->queryLog);
		$this->assertContains('#1 groupBy(flow_id)', $this->queryLog);
		$this->assertLessThan(
			array_search('#1 executeQuery()', $this->queryLog, true),
			array_search('scoped', $this->queryLog, true)
		);
	}

	public function testLatestIdsAreTheNewestIdPerFlowScopedBeforeTheyRun(): void {
		$scoped = [];
		$viewer = new FlowRunViewer(requesterUid: null, ownedFlowIds: []);
		$ids    = $this->counts([[['latest' => '12'], ['latest' => 30]]], $scoped)->latestIds(['f1', 'f2'], $viewer);

		$this->assertSame([12, 30], $ids);
		$this->assertSame([$viewer], $scoped);
		$this->assertContains('#1 param :p1 = ["f1","f2"], 102', $this->queryLog);
		$this->assertNotEmpty(preg_grep('/max\(id\)/', $this->queryLog));
	}

	public function testNoRowsAnswerNothing(): void {
		$scoped = [];
		$this->assertSame([], $this->counts([[]], $scoped)->latestIds(['f1'], new FlowRunViewer(requesterUid: null, ownedFlowIds: [])));
	}
}//end class
