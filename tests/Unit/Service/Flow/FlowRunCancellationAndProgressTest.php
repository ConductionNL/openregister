<?php

/**
 * A run paused between slices shows how far it got, and can be cancelled.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunCancellation;
use OCA\OpenRegister\Service\Flow\FlowRunOutcomeSummary;
use OCA\OpenRegister\Service\Flow\FlowStepCounts;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Tests for cancelling a suspended run, its progress in a list, and named counts in the summary.
 */
final class FlowRunCancellationAndProgressTest extends TestCase {

	/**
	 * A run in a status.
	 *
	 * @param string $status The status.
	 *
	 * @return FlowRun The run.
	 */
	private static function runIn(string $status): FlowRun {
		$run = new FlowRun();
		$run->setUuid('run-1');
		$run->setStatus($status);
		$run->setResumeAt(new DateTime());
		$run->setContext(['resumeState' => ['pages' => ['index' => 40, 'cursor' => 'tok', 'progress' => ['passesDone' => 40, 'cursor' => 'tok', 'slices' => 3]], 'wait' => ['waitingUntil' => 'x']]]);

		return $run;
	}//end run()

	/**
	 * A suspended run is stopped, names who cancelled it, is not resumed, and is written through the mapper.
	 *
	 * @return void
	 */
	public function testASuspendedRunIsCancelled(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->once())->method('update')->willReturnArgument(0);

		$cancelled = (new FlowRunCancellation(mapper: $mapper))->cancel(run: self::runIn(status: FlowRun::STATUS_SUSPENDED), actor: 'ruth');

		$this->assertSame(FlowRun::STATUS_STOPPED, $cancelled?->getStatus());
		$this->assertSame('Cancelled by ruth.', $cancelled?->getError());
		$this->assertNull($cancelled?->getResumeAt());
	}//end testASuspendedRunIsCancelled()

	/**
	 * A running or finished run cannot be cancelled.
	 *
	 * @return void
	 */
	public function testARunningOrFinishedRunIsNotCancelled(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$cancellation = new FlowRunCancellation(mapper: $mapper);

		foreach ([FlowRun::STATUS_RUNNING, FlowRun::STATUS_COMPLETED, FlowRun::STATUS_FAILED, FlowRun::STATUS_STOPPED] as $status) {
			$this->assertNull($cancellation->cancel(run: self::runIn(status: $status), actor: 'ruth'), $status);
		}
	}//end testARunningOrFinishedRunIsNotCancelled()

	/**
	 * A running run nothing has touched for the stale window lost its process and is cancelled.
	 *
	 * @return void
	 */
	public function testARunningRunWhoseProcessIsGoneIsCancelled(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->once())->method('update')->willReturnArgument(0);
		$run = self::runIn(status: FlowRun::STATUS_RUNNING);
		$run->setUpdated(new DateTime('-16 minutes'));

		$cancelled = (new FlowRunCancellation(mapper: $mapper, goneMinutes: 15))->cancel(run: $run, actor: 'ruth');

		$this->assertSame(FlowRun::STATUS_STOPPED, $cancelled?->getStatus());
		$this->assertStringContainsString('over 15 minutes', (string)$cancelled?->getError());
	}//end testARunningRunWhoseProcessIsGoneIsCancelled()

	/**
	 * A running run touched within the stale window may still be walking and is left alone, and so is
	 * every running run when the window is off.
	 *
	 * @return void
	 */
	public function testARunningRunTouchedRecentlyIsNotCancelled(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$recent = self::runIn(status: FlowRun::STATUS_RUNNING);
		$recent->setUpdated(new DateTime('-14 minutes'));
		$old = self::runIn(status: FlowRun::STATUS_RUNNING);
		$old->setUpdated(new DateTime('-2 days'));

		$this->assertNull((new FlowRunCancellation(mapper: $mapper, goneMinutes: 15))->cancel(run: $recent, actor: 'ruth'));
		$this->assertNull((new FlowRunCancellation(mapper: $mapper, goneMinutes: 0))->cancel(run: $old, actor: 'ruth'));
	}//end testARunningRunTouchedRecentlyIsNotCancelled()

	/**
	 * A suspended run's list row shows the progress its sliced steps keep, and only theirs.
	 *
	 * @return void
	 */
	public function testASuspendedRunShowsItsProgress(): void {
		$mapper = new FlowRunMapper(db: $this->createMock(IDBConnection::class));

		$this->assertSame(['pages' => ['passesDone' => 40, 'cursor' => 'tok', 'slices' => 3]], $mapper->progressOf(run: self::runIn(status: FlowRun::STATUS_SUSPENDED)));
		$this->assertNull($mapper->progressOf(run: self::runIn(status: FlowRun::STATUS_COMPLETED)));
	}//end testASuspendedRunShowsItsProgress()

	/**
	 * Named counts are added up over a run's steps; a run without any has no `counts`.
	 *
	 * @return void
	 */
	public function testTheSummaryAddsUpNamedCounts(): void {
		$summary = new FlowRunOutcomeSummary();
		$log = [
			['transition' => 'a', 'report' => [FlowStepCounts::REPORT_KEY => ['relationsUnresolved' => 2]]],
			['transition' => 'b', 'report' => [FlowStepCounts::REPORT_KEY => ['relationsUnresolved' => 3, 'other' => 1]]],
			['transition' => 'c', 'report' => []],
		];

		$this->assertSame(['relationsUnresolved' => 5, 'other' => 1], $summary->summarize(log: $log)[FlowStepCounts::REPORT_KEY]);
		$this->assertArrayNotHasKey(FlowStepCounts::REPORT_KEY, $summary->summarize(log: [['transition' => 'c', 'report' => []]]));
	}//end testTheSummaryAddsUpNamedCounts()
}//end class
