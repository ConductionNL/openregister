<?php

/**
 * Direct tests for FlowHop::stoppedEntry() and FlowHop::suspendedEntry() by name: the run-log
 * entries a Stop step, an oversight veto and a suspension write, apart from the result the
 * walk builds around them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowHopPlan;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\FlowWalkHop;
use OCA\OpenRegister\Service\Flow\FlowWalkPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\Workflow;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSuspension::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
final class FlowHopStopAndSuspendEntriesDirectTest extends TestCase {

	private const MOMENT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}\+00:00$/';

	/**
	 * An oversight veto logs the head (transition, start, step type, status stopped), the reason,
	 * the check id and a duration, in that order, and nothing about items.
	 *
	 * @return void
	 */
	public function testStoppedEntryOfAnOversightVeto(): void {
		$entry = $this->hop(['type' => 'mail'], [['in' => 1]])->stoppedEntry(new FlowStop('vier-ogen niet gehaald', false, 'check-vier-ogen'));

		$this->assertSame(['transition', 'startedAt', 'type', 'status', 'reason', 'checkId', 'durationMs'], array_keys($entry));
		$this->assertSame('beoordelen', $entry['transition']);
		$this->assertMatchesRegularExpression(self::MOMENT, $entry['startedAt']);
		$this->assertSame('mail', $entry['type']);
		$this->assertSame('stopped', $entry['status']);
		$this->assertSame('vier-ogen niet gehaald', $entry['reason']);
		$this->assertSame('check-vier-ogen', $entry['checkId']);
		$this->assertIsInt($entry['durationMs']);
		$this->assertGreaterThanOrEqual(0, $entry['durationMs']);
		$this->assertLessThan(60000, $entry['durationMs']);
	}

	/**
	 * An author's Stop step has no check id, a step without a type logs an empty type, and an
	 * error stop still logs status stopped (only the run result turns it into failed).
	 *
	 * @return void
	 */
	public function testStoppedEntryOfAnAuthorsStopAndAnErrorStop(): void {
		$author = $this->hop([], [])->stoppedEntry(new FlowStop());
		$error  = $this->hop(['type' => 'set'], [])->stoppedEntry(new FlowStop('kapot', true));

		$this->assertNull($author['checkId']);
		$this->assertSame('', $author['type']);
		$this->assertSame('stopped', $author['reason']);
		$this->assertSame('stopped', $author['status']);
		$this->assertSame('stopped', $error['status']);
		$this->assertSame('kapot', $error['reason']);
		$this->assertNull($error['checkId']);
	}

	/**
	 * The stopped entry's duration counts from when the hop was made, not from the stop.
	 *
	 * @return void
	 */
	public function testStoppedEntryDurationCountsFromTheHopsStart(): void {
		$hop = $this->hop(['type' => 'set'], []);
		usleep(20000);

		$this->assertGreaterThanOrEqual(15, $hop->stoppedEntry(new FlowStop('klaar'))['durationMs']);
	}

	/**
	 * A suspension logs only transition, start, status suspended and the reason: no step type,
	 * no duration and no resume moment (the run result carries that).
	 *
	 * @return void
	 */
	public function testSuspendedEntryIsTheShortEntry(): void {
		$hop   = $this->hop(['type' => 'wait'], [['in' => 1]]);
		$entry = $hop->suspendedEntry(new FlowSuspension(new DateTime('2026-12-08T09:00:00+00:00'), 'wacht op termijn'));

		$this->assertSame(['transition', 'startedAt', 'status', 'reason'], array_keys($entry));
		$this->assertSame('beoordelen', $entry['transition']);
		$this->assertMatchesRegularExpression(self::MOMENT, $entry['startedAt']);
		$this->assertSame('suspended', $entry['status']);
		$this->assertSame('wacht op termijn', $entry['reason']);
	}

	/**
	 * A step that reported something before it suspended keeps it on the entry, as a completed step does:
	 * a repeat step pausing between slices reports that slice's outcomes and pages there.
	 *
	 * @return void
	 */
	public function testSuspendedEntryKeepsWhatTheStepReported(): void {
		$pass = $this->pass();
		$report = new \OCA\OpenRegister\Service\Flow\FlowStepReport();
		$pass->context[\OCA\OpenRegister\Service\Flow\FlowStepReport::CONTEXT_KEY] = $report;
		$report->put(key: 'outcomes', value: ['created' => 4]);
		$hop = new FlowWalkHop($pass, new FlowHopPlan(new Transition('beoordelen', 'a', 'b'), ['type' => 'iterate'], []));

		$entry = $hop->suspendedEntry(new FlowSuspension(new DateTime(), 'paused after pass 10'));

		$this->assertSame(['created' => 4], $entry['report']['outcomes']);
	}

	/**
	 * A suspension waiting on a signal (no resume moment) logs the default reason.
	 *
	 * @return void
	 */
	public function testSuspendedEntryWithTheDefaultReason(): void {
		$entry = $this->hop(['type' => 'wait'], [])->suspendedEntry(new FlowSuspension());

		$this->assertSame('suspended', $entry['reason']);
		$this->assertSame('suspended', $entry['status']);
	}

	/**
	 * Both entries of one hop carry the hop's own start moment, taken when the hop was made, and
	 * writing them leaves the pass's log alone (the caller appends them).
	 *
	 * @return void
	 */
	public function testEntriesShareTheHopsStartAndLeaveThePassLogAlone(): void {
		$pass      = $this->pass();
		$pass->log = [['transition' => 'eerder']];
		$hop       = new FlowWalkHop($pass, new FlowHopPlan(new Transition('beoordelen', 'a', 'b'), ['type' => 'set'], []));
		$expected  = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $hop->startedAt), new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.vP');

		$stopped   = $hop->stoppedEntry(new FlowStop('klaar'));
		usleep(2000);
		$suspended = $hop->suspendedEntry(new FlowSuspension());

		$this->assertSame($expected, $stopped['startedAt']);
		$this->assertSame($expected, $suspended['startedAt']);
		$this->assertSame([['transition' => 'eerder']], $pass->log);
	}

	/**
	 * A walk pass over a mocked workflow and dispatcher.
	 *
	 * @return FlowWalkPass
	 */
	private function pass(): FlowWalkPass {
		return new FlowWalkPass(['id' => 'f-1'], $this->createMock(Workflow::class), (object)[], $this->createMock(FlowStepDispatcher::class));
	}

	/**
	 * A hop over the `beoordelen` transition.
	 *
	 * @param array<string, mixed> $step    The step configuration.
	 * @param array<int, mixed>    $itemsIn The hop's input items.
	 *
	 * @return FlowWalkHop
	 */
	private function hop(array $step, array $itemsIn): FlowWalkHop {
		return new FlowWalkHop($this->pass(), new FlowHopPlan(new Transition('beoordelen', 'a', 'b'), $step, $itemsIn));
	}
}
