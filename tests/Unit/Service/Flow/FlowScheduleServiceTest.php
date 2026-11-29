<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service\Flow;

use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowScheduleService;
use OCA\OpenRegister\Service\Flow\FlowUnattributed;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;

class FlowScheduleServiceTest extends TestCase {

	private FlowLocator&MockObject $registry;

	private FlowRunService&MockObject $runs;

	private IAppConfig&MockObject $config;

	/**
	 * last-fire values keyed by config key, mutated by setValueString.
	 */
	private array $store = [];

	private FlowScheduleService $service;

	protected function setUp(): void {
		$this->registry = $this->createMock(FlowLocator::class);
		$this->runs = $this->createMock(FlowRunService::class);
		$this->config = $this->createMock(IAppConfig::class);

		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => $this->store[$key] ?? $default
		);
		$this->config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$this->service = new FlowScheduleService(
			$this->registry,
			$this->runs,
			$this->config,
			$this->createMock(\Psr\Log\LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A candidate as a source reports it.
	 */
	private function candidate(string $id, array $data): array {
		return array_merge(
			['id' => $id, 'enabled' => false, 'trigger' => '', 'cron' => '', 'owner' => null],
			$data
		);
	}//end candidate()

	/**
	 * An enabled schedule, saved an hour before the 10:00 tick most tests use.
	 */
	private function schedule(string $id, string $cron, ?string $owner = null, string $since = '2026-07-25T09:00:00+00:00'): array {
		return $this->candidate($id, ['enabled' => true, 'trigger' => 'schedule', 'cron' => $cron, 'owner' => $owner, 'since' => $since]);
	}//end schedule()

	/**
	 * The next run is read from the last fire, then the last save, then $now, and
	 * reading it records nothing and queues nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-schedule-next-run-read/specs/flow-scheduled-trigger/spec.md#requirement-a-scheduled-flows-next-run-is-readable-without-firing-it-req-sch-005
	 */
	public function testTheNextRunIsReadWithoutFiringOrRecording(): void {
		$this->store['flow_sched_last_fired'] = '2026-07-25T09:58:00+00:00';
		$this->registry->method('scheduledFlows')->willReturn(
			[
				$this->schedule(id: 'fired', cron: '*/5 * * * *'),
				$this->schedule(id: 'saved', cron: '0 6 2 12 *', owner: 'pieter', since: '2026-07-25T09:00:00+00:00'),
				$this->schedule(id: 'unseen', cron: '0 * * * *', owner: 'pieter', since: ''),
				$this->candidate(id: 'disabled', data: ['enabled' => false, 'trigger' => 'schedule', 'cron' => '*/5 * * * *']),
				$this->schedule(id: 'broken', cron: 'not a cron'),
			]
		);
		$this->runs->expects($this->never())->method('queueRun');
		$before = $this->store;

		$next = $this->service->nextRuns(new \DateTimeImmutable('2026-07-25T10:00:30+00:00'));

		$this->assertSame(expected: ['fired', 'saved', 'unseen'], actual: array_keys($next));
		$this->assertSame(expected: '2026-07-25T10:00:00+00:00', actual: $next['fired']->format(DATE_ATOM));
		$this->assertSame(expected: '2026-12-02T06:00:00+00:00', actual: $next['saved']->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
		$this->assertSame(expected: '2026-07-25T11:00:00+00:00', actual: $next['unseen']->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
		$this->assertSame(expected: $before, actual: $this->store, message: 'Reading the next run must not record a baseline or a fire.');
	}//end testTheNextRunIsReadWithoutFiringOrRecording()

	/**
	 * The next run of a flow with a trigger timezone is read in that timezone.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-schedule-next-run-read/specs/flow-scheduled-trigger/spec.md#requirement-a-scheduled-flows-next-run-is-readable-without-firing-it-req-sch-005
	 */
	public function testTheNextRunHonoursTheTriggerTimezone(): void {
		$flow = $this->schedule(id: 'zoned', cron: '0 7 * * *', owner: 'pieter', since: '2026-07-25T09:00:00+00:00');
		$flow['timezone'] = 'Europe/Amsterdam';
		$this->registry->method('scheduledFlows')->willReturn([$flow]);

		$next = $this->service->nextRuns(new \DateTimeImmutable('2026-07-25T10:00:00+00:00'));

		$this->assertSame(expected: '2026-07-26T05:00:00+00:00', actual: $next['zoned']->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
	}//end testTheNextRunHonoursTheTriggerTimezone()

	/**
	 * No flow store answers: no next runs, no error.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-schedule-next-run-read/specs/flow-scheduled-trigger/spec.md#requirement-a-scheduled-flows-next-run-is-readable-without-firing-it-req-sch-005
	 */
	public function testNoFlowStoreReadsNoNextRuns(): void {
		$this->registry->method('scheduledFlows')->willThrowException(new \RuntimeException('no such register'));

		$this->assertSame(expected: [], actual: $this->service->nextRuns(new \DateTimeImmutable('2026-07-25T10:00:00+00:00')));
	}//end testNoFlowStoreReadsNoNextRuns()

	/**
	 * A flow planned for a later date does not fire on the first tick that sees it.
	 *
	 * Planned on 2 November for 2 December (cron `0 6 2 12 *`), seen by the
	 * scheduler six minutes after it was saved. Measuring the next occurrence
	 * from the epoch made it due at once and opened the case a month early.
	 *
	 * @return void
	 */
	public function testANewFlowPlannedForALaterDateWaitsForThatDate(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[$this->schedule('planned', '0 6 2 12 *', 'pieter', '2026-11-02T21:02:39+00:00')]
		);

		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-11-02T21:08:54+00:00')));
	}//end testANewFlowPlannedForALaterDateWaitsForThatDate()

	/**
	 * The same flow fires on the first tick after its date arrives.
	 *
	 * @return void
	 */
	public function testANewFlowFiresOnItsDate(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[$this->schedule('planned', '0 6 2 12 *', 'pieter', '2026-11-02T21:02:39+00:00')]
		);

		$this->runs->expects($this->once())->method('queueRun')->with('planned', $this->callback(fn (FlowRunQueueOptions $o): bool => $o->trigger == 'schedule'));

		$this->assertSame(['planned'], $this->service->fireDueFlows(new DateTimeImmutable('2026-12-02T06:03:00+00:00')));
	}//end testANewFlowFiresOnItsDate()

	/**
	 * An occurrence between the save and the first tick is not lost.
	 *
	 * @return void
	 */
	public function testAnOccurrenceBetweenTheSaveAndTheFirstTickFires(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[$this->schedule('planned', '0 6 2 12 *', 'pieter', '2026-12-02T05:58:00+00:00')]
		);

		$this->runs->expects($this->once())->method('queueRun');

		$this->assertSame(['planned'], $this->service->fireDueFlows(new DateTimeImmutable('2026-12-02T06:03:00+00:00')));
	}//end testAnOccurrenceBetweenTheSaveAndTheFirstTickFires()

	/**
	 * A flow whose save time is unknown starts its clock on first sight.
	 *
	 * It does not fire on that tick, and fires on the first tick after its
	 * next occurrence.
	 *
	 * @return void
	 */
	public function testAFlowWithoutASaveTimeStartsItsClockOnFirstSight(): void {
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('f1', '0 6 2 12 *', 'pieter', '')]);

		$this->runs->expects($this->once())->method('queueRun');

		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-11-02T21:08:54+00:00')));
		$this->assertSame('2026-11-02T21:08:54+00:00', $this->store['flow_sched_last_f1']);
		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-12-01T06:03:00+00:00')));
		$this->assertSame(['f1'], $this->service->fireDueFlows(new DateTimeImmutable('2026-12-02T06:03:00+00:00')));
	}//end testAFlowWithoutASaveTimeStartsItsClockOnFirstSight()

	/**
	 * A recorded fire wins over the save time.
	 *
	 * @return void
	 */
	public function testTheLastFireWinsOverTheSaveTime(): void {
		$this->store['flow_sched_last_f1'] = '2026-07-25T10:00:00+00:00';
		$this->registry->method('scheduledFlows')->willReturn(
			[$this->schedule('f1', '*/5 * * * *', null, '2026-07-25T08:00:00+00:00')]
		);

		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:02:00')));
	}//end testTheLastFireWinsOverTheSaveTime()

	/**
	 * SINGLETON: a due flow whose previous run has not finished is skipped.
	 *
	 * A scheduled flow can outlive its own interval — a pipeline poll on a
	 * five-minute cron easily does — and without this guard tick N+1 starts
	 * while tick N is still going. Two runs of one flow then race on whatever
	 * that flow is bookkeeping, which is the failure openregister#2212
	 * documented one layer down at the object store.
	 *
	 * @return void
	 */
	public function testADueFlowIsSkippedWhileItsPreviousRunIsStillGoing(): void {
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('f1', '*/5 * * * *')]);
		$this->runs->method('hasActiveRun')->with('f1')->willReturn(true);

		$this->runs->expects($this->never())->method('queueRun');

		$fired = $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'));

		$this->assertSame([], $fired);

	}//end testADueFlowIsSkippedWhileItsPreviousRunIsStillGoing()

	/**
	 * Skipping must NOT advance the last-fire marker.
	 *
	 * If it did, a flow skipped at 10:00 would not be due again until 10:05
	 * even though its previous run finished at 10:01 — the pipeline would idle
	 * a whole interval for no reason. Leaving the marker alone means the flow
	 * starts on the first tick after its run completes.
	 *
	 * @return void
	 */
	public function testSkippingDoesNotRecordAFireSoTheFlowStaysDue(): void {
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('f1', '*/5 * * * *')]);
		$this->runs->method('hasActiveRun')->with('f1')->willReturn(true);

		$this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'));

		$this->assertArrayNotHasKey('flow_sched_last_f1', $this->store);

	}//end testSkippingDoesNotRecordAFireSoTheFlowStaysDue()

	public function testADueScheduledFlowFiresAndRecordsTheFire(): void {
		// Never fired; saved at 09:00, so the */5 occurrences since then are due.
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('f1', '*/5 * * * *')]);

		$this->runs->expects($this->once())->method('queueRun')
			->with('f1', $this->callback(fn (FlowRunQueueOptions $o): bool => $o->trigger == 'schedule'));

		$fired = $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'));

		$this->assertSame(['f1'], $fired);
		// A last-fire was recorded, so the next tick will not re-fire immediately.
		$this->assertArrayHasKey('flow_sched_last_f1', $this->store);
	}//end testADueScheduledFlowFiresAndRecordsTheFire()

	/**
	 * FAILING PATH: a flow living in a LEAF APP's store must fire.
	 *
	 * The scheduler used to enumerate one hard-coded store — the
	 * `flow_register`/`flow_schema` pair — so a flow contributed by any other
	 * app was invisible to it and could never fire, however correct its cron.
	 * hermiq's agentflows were the casualty: `hydra-sequencer`,
	 * `hydra-dispatch` and `hydra-lock-reaper` all declared a schedule and the
	 * instance recorded ZERO runs with trigger `schedule`, ever. The scheduler
	 * now asks the resolver registry, so a source is a source wherever it lives.
	 *
	 * @return void
	 */
	public function testAFlowContributedByAnotherAppFires(): void {
		// The registry's answer is deliberately not shaped like an OpenRegister
		// object — it is whatever a contributing app reported.
		$this->registry->method('scheduledFlows')->willReturn(
			[
				$this->schedule('agentflow-uuid', '*/5 * * * *', 'admin'),
			]
		);

		// Four arguments, not five: the scheduler no longer hands an identity
		// down. See testAScheduledRunIsNotAttributedToTheFlowsOwner().
		$this->runs->expects($this->once())->method('queueRun')
			->with('agentflow-uuid', $this->callback(fn (FlowRunQueueOptions $o): bool => $o->trigger == 'schedule'));

		$this->assertSame(
			['agentflow-uuid'],
			$this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'))
		);
	}//end testAFlowContributedByAnotherAppFires()

	/**
	 * A scheduled run is NOT attributed to the flow's owner.
	 *
	 * This inverts the previous behaviour deliberately. or#2158 (fourth
	 * instance) fixed an ownerless scheduled run — `context['triggeredBy']` was
	 * null, every attribution-requiring node refused, and ObjectWriteNode
	 * answered "this flow run has no owner", so every natively-scheduled flow
	 * was silently unable to write — by handing `flow.owner` down as the
	 * identity.
	 *
	 * That solved a loud problem by creating a quiet one. `flow.owner` says who
	 * may EDIT the definition; using it as an acting identity turned authoring a
	 * flow into standing consent to unattended execution as the author, under
	 * whatever triggers anyone later added (ADR-099).
	 *
	 * The scheduler therefore passes no identity at all, and the schedule
	 * TRIGGER NODE's `runAs` answers instead — the one place an author states it
	 * deliberately. Asserting the argument is absent is the whole point: a
	 * regression here is silent, because handing the owner down again produces a
	 * run that works, writes, and is attributed to the wrong person.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function testAScheduledRunIsNotAttributedToTheFlowsOwner(): void {
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('f1', '*/5 * * * *', 'alice')]);

		$this->runs->expects($this->once())->method('queueRun')
			->willReturnCallback(
				function (string $flowId, FlowRunQueueOptions $options) {
					$this->assertSame('f1', $flowId);
					$this->assertSame('schedule', $options->trigger);
					$this->assertNull(
						$options->user,
						"the scheduler must not name an identity — the trigger node's runAs does"
					);

					return new FlowRun();
				}
			);

		$this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'));
	}//end testAScheduledRunIsNotAttributedToTheFlowsOwner()

	public function testAFlowThatFiredRecentlyIsNotDueAgain(): void {
		// Fired at 10:00; the next */5 occurrence is 10:05, so at 10:02 it is
		// not due yet.
		$this->store['flow_sched_last_f1'] = '2026-07-25T10:00:00+00:00';
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('f1', '*/5 * * * *')]);

		$this->runs->expects($this->never())->method('queueRun');

		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:02:00')));
	}//end testAFlowThatFiredRecentlyIsNotDueAgain()

	/**
	 * A disabled flow never runs — and the check lives HERE, not in the source.
	 *
	 * Enumerating through the resolvers means the scheduler now sees flows from
	 * apps it does not control, so `enabled` cannot be something a contributing
	 * app is trusted to have filtered on. This candidate is reported by a source
	 * that did not filter; the scheduler must still decline it. Every hydra flow
	 * currently ships `enabled: false` on purpose, so this is the property that
	 * keeps widening the scheduler's reach from starting ten flows.
	 *
	 * @return void
	 */
	public function testADisabledScheduleDoesNotFire(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[
				$this->candidate('f1', ['enabled' => false, 'trigger' => 'schedule', 'cron' => '*/5 * * * *']),
			]
		);
		$this->runs->expects($this->never())->method('queueRun');
		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00')));
	}//end testADisabledScheduleDoesNotFire()

	public function testANonScheduleTriggerDoesNotFire(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[
				$this->candidate('f1', ['enabled' => true, 'trigger' => 'object.created', 'cron' => '*/5 * * * *']),
			]
		);
		$this->runs->expects($this->never())->method('queueRun');
		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00')));
	}//end testANonScheduleTriggerDoesNotFire()

	public function testAnInvalidOrMissingCronIsSkipped(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[
				$this->candidate('bad', ['enabled' => true, 'trigger' => 'schedule', 'cron' => 'not a cron']),
				$this->candidate('none', ['enabled' => true, 'trigger' => 'schedule']),
			]
		);
		$this->runs->expects($this->never())->method('queueRun');
		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00')));
	}//end testAnInvalidOrMissingCronIsSkipped()

	public function testNoFlowStoreFiresNothing(): void {
		$this->registry->method('scheduledFlows')->willThrowException(new \RuntimeException('no such register'));
		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00')));
	}//end testNoFlowStoreFiresNothing()

	/**
	 * 🔴 ONE UNATTRIBUTED FLOW MUST NOT STOP THE SWEEP.
	 *
	 * This is the invariant the per-flow catch exists for, and it is the one that
	 * fails invisibly. The sweep iterates every due flow; if `FlowUnattributed`
	 * escaped the loop, the FIRST flow missing an identity would abort the pass
	 * and every later flow would silently stop firing. That presents to an
	 * operator as "cron stopped working" — a whole-instance outage — rather than
	 * as a fault in one definition, and the flows that stopped would be the ones
	 * that were fine.
	 *
	 * `FlowDeadEnd` already carries this rule; the identity refusal is new and had
	 * no test. Asserting the SURVIVOR fires is the point: a test that only checked
	 * the broken flow was skipped would pass against a sweep that aborted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function testAnUnattributedFlowDoesNotStopTheFlowsAfterIt(): void {
		$this->registry->method('scheduledFlows')->willReturn(
			[
				$this->schedule('unattributed', '*/5 * * * *'),
				$this->schedule('healthy', '*/5 * * * *'),
			]
		);

		$this->runs->method('queueRun')->willReturnCallback(
			function (string $flowId) {
				if ($flowId === 'unattributed') {
					throw new FlowUnattributed(flowId: $flowId, trigger: 'schedule');
				}

				return new FlowRun();
			}
		);

		$fired = $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'));

		$this->assertSame(
			['healthy'],
			$fired,
			'the flow after the refused one must still fire'
		);
	}//end testAnUnattributedFlowDoesNotStopTheFlowsAfterIt()

	/**
	 * A refused flow records no fire, so it stays due once it is repaired.
	 *
	 * Advancing the last-fire marker on a refusal would make a flow that never
	 * ran look like one that had, and it would then wait a whole interval after
	 * being fixed before trying again.
	 *
	 * @return void
	 */
	public function testARefusedFlowDoesNotRecordAFire(): void {
		$this->registry->method('scheduledFlows')->willReturn([$this->schedule('unattributed', '*/5 * * * *')]);

		$this->runs->method('queueRun')->willReturnCallback(
			static function (string $flowId) {
				throw new FlowUnattributed(flowId: $flowId, trigger: 'schedule');
			}
		);

		$this->service->fireDueFlows(new DateTimeImmutable('2026-07-25 10:00:00'));

		$this->assertArrayNotHasKey('flow_sched_last_unattributed', $this->store);
	}//end testARefusedFlowDoesNotRecordAFire()

	/**
	 * The refusal names both the flow and the trigger.
	 *
	 * They point at different fixes — a manual dispatch with no identity means a
	 * lost session, a schedule one means the trigger node declares no `runAs` —
	 * so an exception carrying only the flow leaves the reader to guess.
	 *
	 * @return void
	 */
	public function testTheRefusalNamesTheFlowAndTheTrigger(): void {
		$refusal = new FlowUnattributed(flowId: 'flow-9', trigger: 'schedule');

		$this->assertSame('flow-9', $refusal->getFlowId());
		$this->assertSame('schedule', $refusal->getTrigger());
		$this->assertStringContainsString('flow-9', $refusal->getMessage());
		$this->assertStringContainsString('schedule', $refusal->getMessage());
		$this->assertStringContainsString(
			'runAs',
			$refusal->getMessage(),
			'the message must name the key an author has to set'
		);
	}//end testTheRefusalNamesTheFlowAndTheTrigger()
	/**
	 * A schedule with a timezone fires on its wall-clock time in that zone.
	 *
	 * `0 7 * * *` in Europe/Amsterdam is 05:00 UTC in summer and 06:00 UTC in
	 * winter. Read in the server's UTC it would fire at 07:00 UTC both times,
	 * two and one hours late.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public function testAScheduleWithATimezoneFiresOnItsLocalTime(): void {
		$summer = $this->schedule('summer', '0 7 * * *', 'pieter', '2026-07-24T12:00:00+00:00');
		$summer['timezone'] = 'Europe/Amsterdam';
		$this->registry->method('scheduledFlows')->willReturn([$summer]);
		$this->runs->expects($this->once())->method('queueRun')->with('summer', $this->anything());

		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25T04:59:00+00:00')));
		$this->assertSame(['summer'], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25T05:01:00+00:00')));
	}//end testAScheduleWithATimezoneFiresOnItsLocalTime()

	/**
	 * In winter the same zoned schedule is an hour later in UTC.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public function testAZonedScheduleFollowsTheZonesWinterOffset(): void {
		$winter = $this->schedule('winter', '0 7 * * *', 'pieter', '2026-12-01T12:00:00+00:00');
		$winter['timezone'] = 'Europe/Amsterdam';
		$this->registry->method('scheduledFlows')->willReturn([$winter]);

		$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-12-02T05:30:00+00:00')));
		$this->assertSame(['winter'], $this->service->fireDueFlows(new DateTimeImmutable('2026-12-02T06:00:30+00:00')));
	}//end testAZonedScheduleFollowsTheZonesWinterOffset()

	/**
	 * Without a timezone, or with one PHP does not know, the cron is read in
	 * the server's timezone, as it was before the key existed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	public function testAScheduleWithoutAKnownTimezoneKeepsTheServersClock(): void {
		$previous = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			$plain = $this->schedule('plain', '0 7 * * *', 'pieter', '2026-07-24T12:00:00+00:00');
			$typo = $this->schedule('typo', '0 7 * * *', 'pieter', '2026-07-24T12:00:00+00:00');
			$typo['timezone'] = 'Europe/Amsterdan';
			$this->registry->method('scheduledFlows')->willReturn([$plain, $typo]);

			$this->assertSame([], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25T05:01:00+00:00')));
			$this->assertSame(['plain', 'typo'], $this->service->fireDueFlows(new DateTimeImmutable('2026-07-25T07:00:30+00:00')));
		} finally {
			date_default_timezone_set($previous);
		}
	}//end testAScheduleWithoutAKnownTimezoneKeepsTheServersClock()
}//end class
