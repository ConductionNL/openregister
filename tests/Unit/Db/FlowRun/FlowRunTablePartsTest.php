<?php

/**
 * The parts FlowRunMapper delegates to are built on one connection and table, and the summary reads are scoped by the same support.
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
use OCA\OpenRegister\Db\FlowRun\FlowRunTableParts;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Db\FlowActivityWindow;

final class FlowRunTablePartsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Parts on a recording connection serving these rows per query.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows Rows per executeQuery().
	 *
	 * @return FlowRunTableParts
	 */
	private function parts(array $rows): FlowRunTableParts {
		$this->queryLog   = [];
		$this->queuedRows = $rows;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new FlowRunTableParts(db: $db, table: 'runs_table', entityEvents: null);
	}//end parts()

	public function testEveryPartWorksOnTheGivenTable(): void {
		$parts = $this->parts([[['uuid' => 'a']], [['flow_id' => 'f1', 'total' => 2]]]);

		$this->assertSame(['a'], $parts->retention->byFlow('f1'));
		$this->assertSame(['f1' => 2], $parts->flowCounts->countSince(new FlowActivityWindow(flowIds: ['f1'], since: new DateTime('2026-12-01')), new FlowRunViewer(requesterUid: null, ownedFlowIds: [])));
		$this->assertSame(['#1 from(runs_table, NULL)', '#2 delete(runs_table, NULL)', '#3 from(runs_table, NULL)'], array_values(preg_grep('/from\(|delete\(/', $this->queryLog)));
	}

	public function testTheSummaryReadsAreScopedByTheSupportToTheViewersOwnFlows(): void {
		$parts = $this->parts([[]]);
		$parts->flowCounts->latestIds(['f1'], new FlowRunViewer(requesterUid: 'bob', ownedFlowIds: ['f1']));

		$unscoped = $this->queryLog;
		$parts    = $this->parts([[]]);
		$parts->flowCounts->latestIds(['f1'], new FlowRunViewer(requesterUid: null, ownedFlowIds: []));

		$this->assertGreaterThan(count($this->queryLog), count($unscoped), 'a named viewer adds a visibility condition');
	}

	public function testFairSharesSplitsTheBatchBetweenTheWaitingFlows(): void {
		$parts = $this->parts([]);
		$asked = [];
		$shares = $parts->fairShares(
			waitingFlows: fn (int $flows): array => ['f1', 'f2'],
			queuedRuns: function (string $flowId, int $runs) use (&$asked): array {
				$asked[$flowId] = $runs;
				return [$flowId . '-run'];
			}
		);

		$this->assertSame(['f1-run', 'f2-run'], $shares->take(limit: 4));
		$this->assertSame(['f1' => 2, 'f2' => 2], $asked);
	}
}//end class
