<?php

/**
 * The progress-report run reads: counts per flow and status, and completed run starts, both limited to one organisation's window.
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
use OCA\OpenRegister\Db\FlowRun\FlowRunConditions;
use OCA\OpenRegister\Db\FlowRun\FlowRunMapperSupport;
use OCA\OpenRegister\Db\FlowRun\FlowRunProgressReads;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;
use OCA\OpenRegister\Db\StoredMomentTrait;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * FlowRunProgressReads builds the window queries and folds their rows.
 *
 * @spec openspec/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */
#[CoversClass(FlowRunProgressReads::class)]
#[UsesClass(FlowRunMapperSupport::class)]
#[UsesClass(FlowRunConditions::class)]
#[UsesClass(FlowRunWindow::class)]
final class FlowRunProgressReadsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The reads over a recording connection that serves these result sets in order.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows One row list per query.
	 *
	 * @return FlowRunProgressReads The reads.
	 */
	private function reads(array $rows): FlowRunProgressReads {
		$this->queryLog   = [];
		$this->queuedRows = $rows;
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new FlowRunProgressReads(db: $db, table: 'openregister_flow_runs', support: new FlowRunMapperSupport());
	}//end reads()

	/**
	 * The window used by every test: organisation org-1, January 2026.
	 *
	 * @return FlowRunWindow The window.
	 */
	private function window(): FlowRunWindow {
		return new FlowRunWindow(organisation: 'org-1', span: [new DateTime('2026-01-01'), new DateTime('2026-02-01')]);
	}//end window()

	/**
	 * Counts are grouped per flow and status, for the window's organisation and dates only.
	 *
	 * @return void
	 */
	public function testCountsAreGroupedPerFlowAndStatusWithinTheWindow(): void {
		$rows   = [['flow_id' => 'f1', 'status' => 'completed', 'total' => '3'], ['flow_id' => 'f1', 'status' => 'failed', 'total' => '1']];
		$counts = $this->reads(rows: [$rows])->countByStatus(flowIds: ['f1', 'f2'], window: $this->window());

		$this->assertSame(expected: ['f1' => ['completed' => 3, 'failed' => 1]], actual: $counts);
		$this->assertContains(needle: '#1 from(openregister_flow_runs, NULL)', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p1 = ["f1","f2"], 102', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 where(in(flow_id, :p1, NULL))', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p2 = org-1, 2', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 andWhere(gte(created, :p3, NULL))', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 andWhere(lte(created, :p4, NULL))', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 groupBy(flow_id, status)', haystack: $this->queryLog);
	}//end testCountsAreGroupedPerFlowAndStatusWithinTheWindow()

	/**
	 * No flows means no query at all.
	 *
	 * @return void
	 */
	public function testNoFlowsNeverQueries(): void {
		$this->assertSame(expected: [], actual: $this->reads(rows: [])->countByStatus(flowIds: [], window: $this->window()));
		$this->assertSame(expected: [], actual: $this->queryLog);
	}//end testNoFlowsNeverQueries()

	/**
	 * Only completed runs of the one flow are read, keyed by uuid with their creation moment.
	 *
	 * @return void
	 */
	public function testCompletedStartsAreKeyedByRunUuid(): void {
		$starts = $this->reads(rows: [[['uuid' => 'r1', 'created' => '2026-01-02 10:00:00'], ['uuid' => '', 'created' => '2026-01-03 10:00:00']]])
			->completedStarts(flowId: 'f1', window: $this->window());

		$this->assertSame(expected: ['r1'], actual: array_keys($starts));
		$this->assertSame(expected: '2026-01-02 10:00:00', actual: $starts['r1']->format('Y-m-d H:i:s'));
		$this->assertContains(needle: '#1 param :p1 = ["f1"], 102', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 param :p5 = completed, 2', haystack: $this->queryLog);
		$this->assertContains(needle: '#1 andWhere(eq(status, :p5, NULL))', haystack: $this->queryLog);
	}//end testCompletedStartsAreKeyedByRunUuid()
}//end class
