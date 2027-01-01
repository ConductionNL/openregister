<?php

/**
 * The flow-queue-fairness scenarios that are decided by FlowRunMapper's own
 * queries: a lone waiting flow, a fresh run under the TTL, what expiry writes,
 * a schedule freed by expiry, and a stale backlog worked off pass by pass.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRun\FlowRunQueueExpirer;
use OCA\OpenRegister\Db\FlowRunQueueExpiry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Scenarios of openspec/specs/flow-queue-fairness/spec.md, against the mapper's
 * recorded queries.
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRunQueueExpiry::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun\FlowRunQueueExpirer::class)]
final class FlowQueueFairnessScenariosTest extends TestCase {
	use RecordsQueries;

	/**
	 * The mapper under test, over a recording connection.
	 *
	 * @var FlowRunMapper
	 */
	private FlowRunMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new FlowRunMapper($this->recordingDb());
	}//end setUp()

	/**
	 * A queued run row as the table holds it.
	 *
	 * @param int    $id     The row id (lower is older).
	 * @param string $flowId The flow.
	 * @param string $status The status.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(int $id, string $flowId='only', string $status=FlowRun::STATUS_QUEUED): array {
		return ['id' => $id, 'uuid' => 'run-' . $id, 'flow_id' => $flowId, 'status' => $status];
	}//end row()

	/**
	 * The statement index of every query that wrote, by its first call.
	 *
	 * @return array<int, string>
	 */
	private function writes(): array {
		$writes = [];
		foreach ($this->queries as $calls) {
			$first = ($calls[0] ?? '');
			if (str_starts_with($first, 'select(') === false) {
				$writes[] = $first;
			}
		}

		return $writes;
	}//end writes()

	/**
	 * @spec openspec/specs/flow-queue-fairness/spec.md#scenario-one-waiting-flow-behaves-exactly-as-before
	 *
	 * @return void
	 */
	public function testOneWaitingFlowTakesAFullBatchOfItsRunsOldestFirst(): void {
		$this->results[] = [['flow_id' => 'only', 'oldest_id' => 3]];
		$this->results[] = array_map(static fn (int $id): array => self::row($id), range(3, 27));

		$runs = $this->mapper->findQueued(limit: 25);

		// The waiting flows are taken longest-waiting first, and the lone flow
		// is asked for the whole batch, not a share of it, oldest row first.
		$this->assertStringContainsString('orderBy(oldest_id, ASC)', $this->sql(0));
		$this->assertStringContainsString('where(eq(status, :p0))', $this->sql(0));
		$this->assertStringContainsString('andWhere(eq(flow_id, :p2)) orderBy(id, ASC) setMaxResults(25)', $this->sql(1));
		$this->assertSame(FlowRun::STATUS_QUEUED, $this->bound(':p1'));
		$this->assertSame('only', $this->bound(':p2'));
		$this->assertCount(25, $runs);
		$this->assertSame(range(3, 27), array_map(static fn (FlowRun $run): int => $run->getId(), $runs));
	}//end testOneWaitingFlowTakesAFullBatchOfItsRunsOldestFirst()

	/**
	 * @spec openspec/specs/flow-queue-fairness/spec.md#scenario-a-fresh-queued-run-is-not-expired
	 *
	 * @return void
	 */
	public function testAFreshQueuedRunIsNotExpired(): void {
		$cutoff = new DateTime('-24 hours');
		$fresh  = new DateTime('-1 hour');

		$expired = (new FlowRunQueueExpirer(runs: $this->mapper))->expire(
			expiry: new FlowRunQueueExpiry(before: $cutoff, reason: 'Expired: waited too long.', limit: 500)
		);

		// The query selects only queued runs created strictly BEFORE the TTL's
		// cut-off; a run queued an hour ago is after it, so the table returns
		// nothing and nothing is written.
		$this->assertStringContainsString('where(eq(status, :p0)) andWhere(lt(created, :p1))', $this->sql(0));
		$this->assertSame(FlowRun::STATUS_QUEUED, $this->bound(':p0'));
		$this->assertSame($cutoff, $this->bound(':p1'));
		$this->assertFalse($fresh < $this->bound(':p1'), 'a run queued an hour ago is not before a 24-hour cut-off');
		$this->assertSame([], $expired);
		$this->assertSame([], $this->writes());
	}//end testAFreshQueuedRunIsNotExpired()

	/**
	 * @spec openspec/specs/flow-queue-fairness/spec.md#scenario-expiring-a-run-runs-nothing
	 *
	 * @return void
	 */
	public function testExpiringARunWritesOnlyItsOwnFailure(): void {
		$this->results[] = [self::row(7, 'f1')];

		$expired = (new FlowRunQueueExpirer(runs: $this->mapper))->expire(
			expiry: new FlowRunQueueExpiry(before: new DateTime('-24 hours'), reason: 'Expired: waited too long.', limit: 500)
		);

		// One read, then one UPDATE of that run's row: no INSERT of a new run,
		// and no other table is touched (no flow, node or step is looked up).
		$this->assertCount(2, $this->queries);
		$this->assertSame(['update(openregister_flow_runs)'], $this->writes());
		foreach ($this->queries as $calls) {
			$this->assertStringNotContainsString('insert(', implode(' ', $calls));
			$this->assertStringNotContainsString('from(openregister_flows)', implode(' ', $calls));
		}

		$this->assertCount(1, $expired);
		$this->assertSame(FlowRun::STATUS_FAILED, $expired[0]->getStatus());
		$this->assertSame('Expired: waited too long.', $expired[0]->getError());
	}//end testExpiringARunWritesOnlyItsOwnFailure()

	/**
	 * @spec openspec/specs/flow-queue-fairness/spec.md#scenario-a-schedule-resumes-once-its-stuck-run-expires
	 *
	 * @return void
	 */
	public function testAScheduleResumesOnceItsStuckRunExpires(): void {
		$table = [self::row(11, 'scheduled')];

		// While the stuck run is queued it counts as active, so the scheduler's
		// guard (hasActiveRun) refuses the flow's next tick.
		$this->results[] = array_values(array_filter($table, static fn (array $row): bool => in_array($row['status'], FlowRun::ACTIVE, true)));
		$this->assertTrue($this->mapper->hasActiveRun('scheduled'));

		$this->results[] = $table;
		$expired         = (new FlowRunQueueExpirer(runs: $this->mapper))->expire(
			expiry: new FlowRunQueueExpiry(before: new DateTime('-24 hours'), reason: 'Expired.', limit: 500)
		);
		$table[0]['status'] = $expired[0]->getStatus();

		// The guard asks for a run in an active status; expiry left a failed
		// one, which is not, so the next tick may fire.
		$this->results[] = array_values(array_filter($table, static fn (array $row): bool => in_array($row['status'], FlowRun::ACTIVE, true)));
		$this->assertFalse($this->mapper->hasActiveRun('scheduled'));
		$this->assertStringContainsString('andWhere(in(status, ', $this->sql(count($this->queries) - 1));
		$this->assertNotContains(FlowRun::STATUS_FAILED, FlowRun::ACTIVE);
		$this->assertSame(FlowRun::STATUS_FAILED, $table[0]['status']);
	}//end testAScheduleResumesOnceItsStuckRunExpires()

	/**
	 * @spec openspec/specs/flow-queue-fairness/spec.md#scenario-a-very-large-stale-backlog-is-expired-over-several-passes
	 *
	 * @return void
	 */
	public function testAVeryLargeStaleBacklogIsExpiredOverSeveralPasses(): void {
		$table = array_map(static fn (int $id): array => self::row($id, 'burst'), range(1, 5));
		$cap   = 2;
		$per   = [];

		for ($pass = 0; $pass < 4; $pass++) {
			$before = count($this->queries);
			// The table answers the query as a database would: queued rows only,
			// oldest first, at most setMaxResults of them.
			$queued          = array_values(array_filter($table, static fn (array $row): bool => $row['status'] === FlowRun::STATUS_QUEUED));
			$this->results[] = array_slice($queued, 0, $cap);

			$expired = (new FlowRunQueueExpirer(runs: $this->mapper))->expire(
				expiry: new FlowRunQueueExpiry(before: new DateTime('-24 hours'), reason: 'Expired.', limit: $cap)
			);

			$this->assertStringContainsString('orderBy(id, ASC) setMaxResults(' . $cap . ')', $this->sql($before));
			foreach ($expired as $run) {
				foreach ($table as $i => $row) {
					if ($row['id'] === $run->getId()) {
						$table[$i]['status'] = $run->getStatus();
					}
				}
			}

			$per[] = count($expired);
		}//end for

		// At most the cap per pass; later passes take the remainder.
		$this->assertSame([2, 2, 1, 0], $per);
		$this->assertSame([FlowRun::STATUS_FAILED], array_values(array_unique(array_column($table, 'status'))));
	}//end testAVeryLargeStaleBacklogIsExpiredOverSeveralPasses()
}//end class
