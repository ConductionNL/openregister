<?php

/**
 * A cross-flow run list reads light rows, and still says how each run ended.
 *
 * A run's log holds every step's full input and output, megabytes per run for
 * a synchronization flow, so a page of 200 whole runs exhausted the memory
 * limit (measured: 106 runs, 134 MB of log, HTTP 500).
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
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunFilter;
use OCA\OpenRegister\Db\FlowRunListing;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

final class FlowRunMapperLightListTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A mapper on a recording connection serving these rows per query.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $rows Rows per executeQuery().
	 *
	 * @return FlowRunMapper The mapper.
	 */
	private function mapper(array $rows): FlowRunMapper {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = $rows;

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		return new FlowRunMapper($db);
	}

	private function runOf(int $id, string $status): FlowRun {
		$run = new FlowRun();
		$run->setId($id);
		$run->setUuid('run-' . $id);
		$run->setStatus($status);

		return $run;
	}

	public function testALightListingSelectsNoWorkingState(): void {
		$mapper = $this->mapper([[['id' => 1, 'uuid' => 'r1', 'flow_id' => 'f1', 'status' => 'completed']]]);

		$runs = $mapper->findAllRuns(
			new FlowRunListing(filter: new FlowRunFilter(flowIds: ['f1', 'f2']), columns: FlowRunMapperInterface::LIGHT_COLUMNS),
			new FlowRunViewer(requesterUid: null, ownedFlowIds: [])
		);

		$this->assertSame('#1 select(' . implode(', ', FlowRunMapperInterface::LIGHT_COLUMNS) . ')', $this->queryLog[0]);
		foreach (['marking', 'place_items', 'items', 'context', 'log'] as $heavy) {
			$this->assertNotContains($heavy, FlowRunMapperInterface::LIGHT_COLUMNS);
		}

		$this->assertNull($runs[0]->getLog());
	}

	public function testAWholeListingStillSelectsEverything(): void {
		$mapper = $this->mapper([[]]);

		$mapper->findAllRuns(new FlowRunListing(), new FlowRunViewer(requesterUid: null, ownedFlowIds: []));

		$this->assertSame('#1 select(*)', $this->queryLog[0]);
	}

	/**
	 * A stop at an End step reads as completed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-run-that-reached-its-end-step
	 */
	public function testAStopAtAnEndStepReadsAsCompleted(): void {
		$log = [['transition' => 'write', 'status' => 'completed'], ['transition' => 'end', 'status' => 'stopped', 'checkId' => null]];
		$mapper = $this->mapper([[['log' => json_encode($log)]]]);

		$this->assertSame('completed', $mapper->outcomeOf($this->runOf(7, FlowRun::STATUS_STOPPED)));
		$this->assertContains('#1 select(log)', $this->queryLog);
	}

	/**
	 * A stop named by an oversight check's checkId stays stopped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-run-an-oversight-check-stopped
	 */
	public function testAStopByACheckStaysStopped(): void {
		$log = [['transition' => 'gate', 'status' => 'stopped', 'checkId' => 'four-eyes']];
		$mapper = $this->mapper([[['log' => json_encode($log)]]]);

		$this->assertSame('stopped', $mapper->outcomeOf($this->runOf(7, FlowRun::STATUS_STOPPED)));
	}

	public function testAStoppedRunWithoutALogStaysStopped(): void {
		$mapper = $this->mapper([[]]);

		$this->assertSame('stopped', $mapper->outcomeOf($this->runOf(7, FlowRun::STATUS_STOPPED)));
	}

	public function testAnyOtherStatusIsItsOwnOutcomeWithoutReadingTheLog(): void {
		$mapper = $this->mapper([]);

		$this->assertSame('failed', $mapper->outcomeOf($this->runOf(8, FlowRun::STATUS_FAILED)));
		$this->assertSame([], $this->queryLog);
	}

	public function testARunReadWithItsLogIsNotReadAgain(): void {
		$mapper = $this->mapper([]);
		$run = $this->runOf(9, FlowRun::STATUS_STOPPED);
		$run->setLog([['transition' => 'end', 'status' => 'stopped']]);

		$this->assertSame('completed', $mapper->outcomeOf($run));
		$this->assertSame([], $this->queryLog);
	}

	public function testALightRowLeavesTheWorkingStateOutAndCarriesTheOutcome(): void {
		$run = $this->runOf(7, FlowRun::STATUS_STOPPED);
		$run->setFlowId('flow-a');

		$row = $run->jsonSerializeSummary(outcome: 'completed');

		foreach (['marking', 'placeItems', 'items', 'context', 'log'] as $heavy) {
			$this->assertArrayNotHasKey($heavy, $row);
		}

		$this->assertSame('stopped', $row['status']);
		$this->assertSame('completed', $row['outcome']);
		$this->assertSame('flow-a', $row['flowId']);
	}
}//end class
tests/Unit/Service/Flow/FlowTriggerValidatorTest.php: @spec anchor not found in openspec/specs/delegation-grants/spec.md → #scenario-a-trigger-naming-an-ungranted-user-is-refused-at-save
tests/Unit/Service/Flow/FlowTriggerValidatorTest.php: @spec anchor not found in openspec/specs/delegation-grants/spec.md → #scenario-a-trigger-naming-the-author-is-unaffected
