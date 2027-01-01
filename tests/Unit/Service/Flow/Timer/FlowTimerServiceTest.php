<?php

/**
 * The timer lifecycle against fakes with real semantics: arm-time refusals,
 * the anchor, the hersteltermijn remainder, a business-day term across a
 * weekend, bounded extension, supersession with inherited rungs, cancellation
 * by completion, the four distinct expiry outcomes, rung idempotency across
 * passes and restarts, and the fire_at identity after EVERY operation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Timer\SlaAddition;
use DateTimeZone;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerFire;
use OCA\OpenRegister\Db\FlowTimerEvent;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Exception\FlowTimerStateException;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef;
use OCA\OpenRegister\Service\Flow\Timer\RollRule;
use OCA\OpenRegister\Service\Flow\Timer\EscalationLadderService;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerDefinitionStore;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerArithmetic;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;
use OCA\OpenRegister\Service\Flow\Timer\TimerExtensionRequest;
use OCA\OpenRegister\Service\Flow\Timer\TimerSuspension;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerStorage;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerSubjects;
use OCA\OpenRegister\Service\Flow\Timer\LifecycleTimerOutcome;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculator;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use OCA\OpenRegister\Service\Task\TimerOutcome;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerDeadlines::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerProjection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerValues::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimer::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerEvent::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerEventMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerFireMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\Task::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskMapper::class)]
#[CoversClass(\OCA\OpenRegister\Event\FlowTimerFiredEvent::class)]
#[CoversClass(\OCA\OpenRegister\Exception\TaskConflictException::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\EscalationLadderService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\SlaCalculator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar::class)]
#[CoversClass(\OCA\OpenRegister\Db\FlowTimerFire::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHours::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingDayRoll::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerLedgerEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\EscalationRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\SlaAddition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarSpan::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer\TimerSubject::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\CalendarRoll::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\EscalationAudience::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\EscalationNotice::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerArithmetic::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerExtension::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerStorage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerSubjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\MomentShift::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\RollRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\RungTimeline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\RungPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\TimerDecision::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\TimerExtensionGrant::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\TimerExtensionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\TimerFiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\TimerSuspension::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\UnitConversion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarHolidays::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TimerOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Timer\TimerSuccession::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowTimerServiceTest extends TestCase {

	private InMemoryTimerStore $store;

	private TaskService&MockObject $taskService;

	private WorkingCalendarService $calendars;

	private SlaCalculator $calculator;

	/**
	 * @var array<int, FlowTimerFiredEvent>
	 */
	private array $dispatched = [];

	/**
	 * Applies lifecycle timers' transitions to their objects; null leaves object subjects advisory.
	 *
	 * @var LifecycleTimerOutcome|null
	 */
	private ?LifecycleTimerOutcome $objectOutcome = null;

	/**
	 * Run after each dispatched event, to let a test act as a concurrent pass.
	 *
	 * @var (callable(object): void)|null
	 */
	private $onDispatch = null;

	private FlowTimerService $service;

	private DateTimeZone $tz;

	protected function setUp(): void {
		parent::setUp();
		$this->tz = new DateTimeZone('Europe/Amsterdam');
		$db = $this->createMock(IDBConnection::class);
		$this->store = new InMemoryTimerStore(db: $db);
		$this->taskService = $this->createMock(TaskService::class);
		$this->calculator = new SlaCalculator();
		$this->service = $this->buildService();
	}//end setUp()

	/**
	 * Compare this test's ledger rows with `fixtures/flow-timer-ledger-golden.json`.
	 *
	 * Timer uuids, in the timer field and inside reasons, are replaced by their
	 * order of first appearance. Set
	 * `OR_GOLDEN_WRITE=1` to rewrite the recording.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$path = __DIR__ . '/fixtures/flow-timer-ledger-golden.json';
		$golden = [];
		if (file_exists($path) === true) {
			$golden = json_decode((string)file_get_contents($path), true);
		}

		$key = $this->name() . ' ' . $this->dataName();
		$rows = self::ledgerRows(events: $this->store->events);
		if (getenv('OR_GOLDEN_WRITE') === '1') {
			$golden[$key] = $rows;
			ksort($golden);
			@mkdir(dirname($path));
			file_put_contents($path, json_encode($golden, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
		} elseif ($this->status()->isSuccess() === true) {
			self::assertArrayHasKey($key, $golden, 'No ledger recording for ' . $key);
			self::assertSame($golden[$key], $rows);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Every recorded field of the ledger rows, timer uuids by order of appearance.
	 *
	 * @param array<int, FlowTimerEvent> $events The rows.
	 *
	 * @return array<int, array<string, mixed>> The rows as plain values.
	 */
	private static function ledgerRows(array $events): array {
		$uuids = [];
		$format = static fn (?\DateTimeInterface $at): ?string => $at?->format('Y-m-d\TH:i:sP');
		foreach ($events as $event) {
			$uuids[(string)$event->getTimerUuid()] ??= count($uuids);
		}

		$names = array_map(static fn (int $n): string => 'timer#' . $n, $uuids);
		$rows = [];
		foreach ($events as $event) {
			$rows[] = [
				'timer' => $uuids[(string)$event->getTimerUuid()],
				'type' => $event->getType(),
				'actor' => $event->getActor(),
				'reason' => strtr((string)$event->getReason(), $names),
				'priorFireAt' => $format($event->getPriorFireAt()),
				'newFireAt' => $format($event->getNewFireAt()),
				'daysImpact' => var_export($event->getDaysImpact(), true),
				'basis' => $event->getBasis(),
				'unrolledAt' => $format($event->getUnrolledAt()),
				'rolledBy' => $event->getRolledBy(),
				'created' => self::moment(at: $event->getCreated()),
			];
		}

		return $rows;
	}//end ledgerRows()

	/**
	 * A row's creation moment; a wall-clock moment (within the hour) reads `now`.
	 *
	 * @param \DateTimeInterface|null $at The moment.
	 *
	 * @return string|null The moment.
	 */
	private static function moment(?\DateTimeInterface $at): ?string {
		if ($at !== null && abs($at->getTimestamp() - time()) < 3600) {
			return 'now';
		}

		return $at?->format('Y-m-d\TH:i:sP');
	}//end moment()

	/**
	 * A service over the SAME store: a "restart" keeps the rows and loses everything else.
	 */
	private function buildService(): FlowTimerService {
		$definitions = $this->createMock(FlowTimerDefinitionStore::class);
		$definitions->method('calendars')->willReturn(self::calendars());
		$definitions->method('ladders')->willReturn(EscalationLadderServiceTest::seededLadders());
		$this->calendars = new WorkingCalendarService(definitions: $definitions);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			$this->dispatched[] = $event;
			if ($this->onDispatch !== null) {
				($this->onDispatch)($event);
			}
		});

		return new FlowTimerService(
			storage: new FlowTimerStorage(timers: $this->store->timerMapper(), fires: $this->store->fireMapper(), events: $this->store->eventMapper(), db: $this->createMock(IDBConnection::class)),
			subjects: new FlowTimerSubjects(tasks: $this->store->taskMapper(), taskService: $this->taskService, dispatcher: $dispatcher, objects: $this->objectOutcome),
			arithmetic: new FlowTimerArithmetic(
				calendars: $this->calendars,
				calculator: $this->calculator,
				ladder: new EscalationLadderService(definitions: $definitions, calculator: $this->calculator)
			),
			logger: new NullLogger()
		);
	}//end buildService()

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function calendars(): array {
		$data = json_decode((string)file_get_contents(__DIR__ . '/../../../../../lib/Settings/flow_timer_register.json'), true);
		$calendars = [];
		foreach ($data['components']['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') === 'working-calendar') {
				unset($object['@self']);
				$calendars[$object['slug']] = $object;
			}
		}

		return $calendars;
	}//end calendars()

	private function at(string $when): DateTimeImmutable {
		return new DateTimeImmutable($when, $this->tz);
	}//end at()

	private function task(string $uuid = 'task-1', string $performerType = Task::PERFORMER_USER, ?string $assignee = 'alice'): Task {
		$task = new Task();
		$task->setId(1);
		$task->setUuid($uuid);
		$task->setState(Task::STATE_ACTIVE);
		$task->setPerformerType($performerType);
		$task->setAssignee($assignee);
		$this->store->tasks[$uuid] = $task;

		return $task;
	}//end task()

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function config(array $overrides = []): array {
		return array_merge(
			[
				'subjectType' => 'task',
				'subjectUuid' => 'task-1',
				'purpose' => 'due',
				'legalEffect' => 'servicenorm',
				'sla' => ['value' => 56, 'unit' => 'calendarDays'],
				'anchorEventAt' => $this->at('2026-09-01 09:00'),
				'ladder' => 'nl-termijn-default',
			],
			$overrides
		);
	}//end config()

	/**
	 * The identity every armed timer satisfies, and NULLs every suspended one has.
	 */
	private function assertInvariants(FlowTimer $timer): void {
		$calendar = $this->calendars->resolve(calendarSlug: $timer->getCalendarSlug(), organisation: $timer->getOrganisation());
		if ($timer->getState() === FlowTimer::STATE_ARMED) {
			// The invariant now includes the roll, because the roll is part of
			// where the deadline IS: fire_at = roll(add(...)). Left out, this
			// would fail every rolling timer and, worse, would keep passing if
			// the roll silently stopped being applied.
			$expected = $this->calculator->roll(moment: $this->calculator->add(new SlaAddition(start: DateTimeImmutable::createFromInterface($timer->getRunningSince()), value: (float)$timer->getBudgetValue() - (float)$timer->getConsumedValue(), unit: (string)$timer->getBudgetUnit(), calendar: $calendar)), rule: new RollRule(roll: (string)($timer->getRollToWorkingDay() ?? 'none'), calendar: $calendar))['at'];
			self::assertNotNull($timer->getFireAt());
			self::assertEqualsWithDelta($expected->getTimestamp(), $timer->getFireAt()->getTimestamp(), 1, 'fire_at = roll(add(running_since, budget - consumed))');
		}

		if ($timer->getState() === FlowTimer::STATE_SUSPENDED) {
			self::assertNull($timer->getFireAt());
			self::assertNull($timer->getRunningSince());
			self::assertNull($timer->getNextRungAt());
		}

		if ($timer->getSubjectType() === 'task' && isset($this->store->tasks[(string)$timer->getSubjectUuid()]) === true) {
			$task = $this->store->tasks[(string)$timer->getSubjectUuid()];
			$open = array_filter(
				$this->store->timers,
				static fn (FlowTimer $t): bool => $t->getSubjectUuid() === $timer->getSubjectUuid() && $t->isOpen() && $t->getFireAt() !== null
			);
			$due = array_filter($open, static fn (FlowTimer $t): bool => $t->getPurpose() === 'due');
			$expiry = array_filter($open, static fn (FlowTimer $t): bool => $t->getPurpose() === 'expiry');
			self::assertSame(
				self::earliest($due),
				($task->getDueAt() === null) ? null : $task->getDueAt()->getTimestamp(),
				'task.due_at is the earliest open due timer'
			);
			self::assertSame(
				self::earliest($expiry),
				($task->getExpiresAt() === null) ? null : $task->getExpiresAt()->getTimestamp(),
				'task.expires_at is the earliest open expiry timer'
			);
		}
	}//end assertInvariants()

	/**
	 * @param array<int|string, FlowTimer> $timers
	 */
	private static function earliest(array $timers): ?int {
		$min = null;
		foreach ($timers as $timer) {
			$ts = $timer->getFireAt()->getTimestamp();
			if ($min === null || $ts < $min) {
				$min = $ts;
			}
		}

		return $min;
	}//end earliest()

	/**
	 * A term that ends on a Sunday, with the roll asked for, ends on Monday —
	 * and the timer, its description and its ledger all say why.
	 *
	 * 33 calendar days from Tuesday 1 September 2026 is Sunday 4 October. The
	 * budget is long enough for the seeded ladder's 14-day preBreach rung to
	 * fit inside it, which is what a real statutory term looks like.
	 *
	 * @return void
	 */
	public function testArmRollsTheDeadlineOffASundayAndSaysWhy(): void {
		$timer = $this->service->arm(config: $this->config(['sla' => ['value' => 33, 'unit' => 'calendarDays', 'rollToWorkingDay' => 'next']]), act: FlowTimerAct::of(actor: 'alice', now: $this->at('2026-09-01 09:00')));

		self::assertSame('2026-10-05 09:00 Monday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d H:i l'));
		self::assertSame('2026-10-04', $timer->getUnrolledAt()->setTimezone($this->tz)->format('Y-m-d'));
		self::assertSame('weekend', $timer->getRolledBy());
		$this->assertInvariants($timer);

		$described = $this->service->describe(timer: $timer, now: $this->at('2026-09-02 09:00'));
		self::assertStringStartsWith('2026-10-04', (string)$described['unrolledAt']);
		self::assertSame('weekend', $described['rolledBy']);

		// The ledger carries it too: an auditor a year later reads the event,
		// not the row, and the row only ever holds the CURRENT deadline.
		$armed = $this->service->history(uuid: (string)$timer->getUuid())[0];
		self::assertSame('weekend', $armed->getRolledBy());
		self::assertSame('2026-10-04', $armed->getUnrolledAt()->setTimezone($this->tz)->format('Y-m-d'));
	}//end testArmRollsTheDeadlineOffASundayAndSaysWhy()

	/**
	 * A term ending Saturday 3 October 2026 rolls to Monday; its description says the Saturday and why.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-the-handler-reads-why-the-term-moved
	 * @e2e flow-business-timers::the-handler-reads-why-the-term-moved
	 *
	 * @return void
	 */
	public function testTheHandlerReadsWhyASaturdayTermMoved(): void {
		$timer = $this->service->arm(config: $this->config(['sla' => ['value' => 32, 'unit' => 'calendarDays', 'rollToWorkingDay' => 'next']]), act: FlowTimerAct::of(actor: 'alice', now: $this->at('2026-09-01 09:00')));

		self::assertSame('2026-10-05 Monday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d l'));
		$described = $this->service->describe(timer: $timer, now: $this->at('2026-09-02 09:00'));
		self::assertStringStartsWith('2026-10-03', (string)$described['unrolledAt']);
		self::assertSame('weekend', $described['rolledBy']);
	}//end testTheHandlerReadsWhyASaturdayTermMoved()

	/**
	 * The control, and the one that keeps the default off: the same term with
	 * no roll asked for still ends on the Sunday.
	 *
	 * @return void
	 */
	public function testArmWithoutARollKeepsTheSunday(): void {
		$timer = $this->service->arm(config: $this->config(['sla' => ['value' => 33, 'unit' => 'calendarDays']]), act: FlowTimerAct::of(actor: 'alice', now: $this->at('2026-09-01 09:00')));

		self::assertSame('2026-10-04 09:00 Sunday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d H:i l'));
		self::assertNull($timer->getUnrolledAt());
		self::assertNull($timer->getRolledBy());
		self::assertSame('none', $timer->getRollToWorkingDay());
	}//end testArmWithoutARollKeepsTheSunday()

	/**
	 * 42 calendar days from Monday 15 February 2027 is Tweede Paasdag (29 March); with the roll the term ends on Tuesday at the anchor's time.
	 *
	 * The term also crosses the switch to summer time (28 March), so 09:00 local stays 09:00.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-six-week-term-ending-on-easter-monday-ends-on-tuesday
	 * @e2e flow-business-timers::a-six-week-term-ending-on-easter-monday-ends-on-tuesday
	 *
	 * @return void
	 */
	public function testASixWeekTermEndingOnEasterMondayEndsOnTuesday(): void {
		$timer = $this->service->arm(
			config: $this->config(['sla' => ['value' => 42, 'unit' => 'calendarDays', 'rollToWorkingDay' => 'next'], 'anchorEventAt' => $this->at('2027-02-15 09:00')]),
			act: FlowTimerAct::of(actor: 'alice', now: $this->at('2027-02-15 09:00'))
		);

		self::assertSame('2027-03-30 09:00 Tuesday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d H:i l'));
		self::assertSame('2027-03-29', $timer->getUnrolledAt()->setTimezone($this->tz)->format('Y-m-d'));
		$this->assertInvariants($timer);
	}//end testASixWeekTermEndingOnEasterMondayEndsOnTuesday()

	/**
	 * The same six-week term without the roll keeps Tweede Paasdag.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-term-without-the-option-keeps-its-sunday
	 * @e2e flow-business-timers::a-term-without-the-option-keeps-its-sunday
	 *
	 * @return void
	 */
	public function testTheSameTermWithoutTheRollKeepsEasterMonday(): void {
		$timer = $this->service->arm(
			config: $this->config(['sla' => ['value' => 42, 'unit' => 'calendarDays'], 'anchorEventAt' => $this->at('2027-02-15 09:00')]),
			act: FlowTimerAct::of(actor: 'alice', now: $this->at('2027-02-15 09:00'))
		);

		self::assertSame('2027-03-29 09:00 Monday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d H:i l'));
		self::assertNull($timer->getUnrolledAt());
	}//end testTheSameTermWithoutTheRollKeepsEasterMonday()

	/**
	 * One business day from Friday 12 March 2027 at 23:30 in Amsterdam (22:30Z) ends Monday 23:30, not Sunday.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-late-evening-anchor-counts-from-the-right-date
	 * @e2e flow-business-timers::a-late-evening-anchor-counts-from-the-right-date
	 *
	 * @return void
	 */
	public function testALateEveningAnchorCountsFromTheLocalDate(): void {
		$anchor = new DateTimeImmutable('2027-03-12T23:30:00+01:00');
		$timer  = $this->service->arm(
			config: $this->config(['sla' => ['value' => 1, 'unit' => 'businessDays'], 'anchorEventAt' => $anchor, 'ladder' => null]),
			act: FlowTimerAct::of(actor: 'alice', now: $anchor)
		);

		self::assertSame('2027-03-15T23:30:00+01:00 Monday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d\TH:i:sP l'));
	}//end testALateEveningAnchorCountsFromTheLocalDate()

	public function testArmStoresTheAnchorAndProjectsOntoTheTask(): void {
		$this->task();
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: 'alice', now: $this->at('2026-09-01 09:00')));

		self::assertSame(FlowTimer::STATE_ARMED, $timer->getState());
		self::assertSame('2026-09-01 09:00', $timer->getAnchorAt()->format('Y-m-d H:i'));
		self::assertSame('2026-10-27 09:00', $timer->getFireAt()->format('Y-m-d H:i'), '56 calendar days');
		self::assertSame('2026-10-13 09:00', $timer->getNextRungAt()->format('Y-m-d H:i'), 'the 14-day rung');
		self::assertSame('2026-10-27 09:00', $this->store->tasks['task-1']->getDueAt()->format('Y-m-d H:i'));
		self::assertNull($this->store->tasks['task-1']->getExpiresAt());
		self::assertCount(1, $this->store->events);
		self::assertSame(FlowTimerEvent::TYPE_ARMED, $this->store->events[0]->getType());
		self::assertSame('alice', $this->store->events[0]->getActor());
		$this->assertInvariants($timer);
	}//end testArmStoresTheAnchorAndProjectsOntoTheTask()

	/**
	 * A timer armed on a subject with no run and no node is accepted, and its
	 * clock is the one a run-bound timer on the same subject gets.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-run-is-not-required
	 *
	 * @return void
	 */
	public function testATimerWithoutARunOrNodeIsArmedLikeARunBoundOne(): void {
		$this->task();
		$act        = FlowTimerAct::of(actor: 'alice', now: $this->at('2026-09-01 09:00'));
		$standalone = $this->service->arm(config: $this->config(), act: $act);
		$runBound   = $this->service->arm(config: $this->config(['runUuid' => 'run-1', 'nodeId' => 'decide', 'purpose' => 'expiry']), act: $act);

		self::assertNull($standalone->getRunUuid());
		self::assertNull($standalone->getNodeId());
		self::assertSame('run-1', $runBound->getRunUuid());
		self::assertSame(FlowTimer::STATE_ARMED, $standalone->getState());
		self::assertSame($runBound->getState(), $standalone->getState());
		self::assertSame($runBound->getFireAt()->format('Y-m-d H:i'), $standalone->getFireAt()->format('Y-m-d H:i'));
		self::assertSame($runBound->getNextRungAt()->format('Y-m-d H:i'), $standalone->getNextRungAt()->format('Y-m-d H:i'));
		$this->assertInvariants($standalone);
	}//end testATimerWithoutARunOrNodeIsArmedLikeARunBoundOne()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#the-clock-starts-after-the-window-closes
	 *
	 * @return void
	 */
	public function testTheClockStartsTheDayAfterTheWindowCloses(): void {
		// Objection received on the 3rd, window closes on the 20th, term anchored to window_closed + 1 calendar day.
		$timer = $this->service->arm(config: $this->config([
				'subjectType' => 'object',
				'subjectUuid' => 'bezwaar-1',
				'anchorEvent' => 'window_closed',
				'anchorEventAt' => $this->at('2026-03-20 00:00'),
				'anchorOffset' => 1,
				'anchorOffsetUnit' => 'calendarDays',
				'sla' => ['value' => 6, 'unit' => 'businessDays'],
				'ladder' => null,
			]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-03-03 10:00')));
		self::assertSame('2026-03-21', $timer->getAnchorAt()->format('Y-m-d'), 'the term starts on the 21st, not the 3rd');
		self::assertSame('window_closed', $timer->getAnchorEvent());
		self::assertSame(1, $timer->getAnchorOffset());
		self::assertSame('calendarDays', $timer->getAnchorOffsetUnit());
		self::assertNull($timer->getRunUuid(), 'a run is not required');
		self::assertNull($timer->getNextRungAt(), 'no ladder, no rung');
		$this->assertInvariants($timer);
	}//end testTheClockStartsTheDayAfterTheWindowCloses()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#an-unknown-calendar-is-refused-not-downgraded
	 *
	 * @return void
	 */
	public function testAnUnknownCalendarIsRefusedNotDowngraded(): void {
		$this->task();
		try {
			$this->service->arm(config: $this->config(['calendar' => 'moon-phases']), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
			self::fail('armed against a calendar that does not exist');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString("Working calendar 'moon-phases' does not exist", $refused->getMessage());
		}

		self::assertSame([], $this->store->timers, 'no timer was created with a substituted calendar');
	}//end testAnUnknownCalendarIsRefusedNotDowngraded()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-service-standard-cannot-enforce
	 * @e2e flow-business-timers::a-service-standard-cannot-enforce
	 */
	public function testOnlyAWettelijkExpiryTimerMayEnforce(): void {
		$this->task();
		try {
			$this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'servicenorm', 'onExpiry' => 'skip']), act: FlowTimerAct::of(actor: null, now: null));
			self::fail('a servicenorm timer accepted an enforcing outcome');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString("only a 'wettelijk' timer may carry an enforcing outcome", $refused->getMessage());
		}

		try {
			$this->service->arm(config: $this->config(['purpose' => 'due', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip']), act: FlowTimerAct::of(actor: null, now: null));
			self::fail('a due timer accepted an enforcing outcome');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('only an expiry timer enforces', $refused->getMessage());
		}

		try {
			$this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'vanish']), act: FlowTimerAct::of(actor: null, now: null));
			self::fail('an unknown outcome was accepted');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('use skip, error, dead_letter or transition:<action>', $refused->getMessage());
		}

		$ok = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'transition:approve']), act: FlowTimerAct::of(actor: null, now: null));
		self::assertTrue($ok->isEnforcing());
		self::assertSame([], array_filter($this->store->timers, static fn (FlowTimer $t): bool => $t->getOnExpiry() === 'skip'));
	}//end testOnlyAWettelijkExpiryTimerMayEnforce()

	public function testAPreBreachRuleBeyondTheSlaIsRefusedAtArmTimeNamingTheAnchor(): void {
		$this->task();
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('before the anchor 2026-09-01T09:00:00+02:00');
		$this->service->arm(config: $this->config([
				'sla' => ['value' => 48, 'unit' => 'hours'],
				'ladder' => null,
				'escalationRules' => [['trigger' => 'preBreach', 'offset' => 5, 'offsetUnit' => 'businessDays', 'notifyRole' => 'handler']],
			]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
	}//end testAPreBreachRuleBeyondTheSlaIsRefusedAtArmTimeNamingTheAnchor()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#a-hersteltermijn-pause-returns-the-remainder-intact
	 *
	 * @return void
	 */
	public function testAHersteltermijnPauseReturnsTheRemainderIntact(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: 'alice', now: $start));
		$uuid = (string)$timer->getUuid();

		// Day 19: suspended for a 14-day hersteltermijn.
		$suspended = $this->service->suspend(
			suspension: new TimerSuspension(
				uuid: $uuid,
				reason: 'Hersteltermijn: aanvulling gevraagd',
				until: $start->modify('+33 days'),
				basis: 'Awb 4:15'
			),
			act: new FlowTimerAct(actor: 'bob', now: $start->modify('+19 days'))
		);
		self::assertSame(FlowTimer::STATE_SUSPENDED, $suspended->getState());
		self::assertEqualsWithDelta(19.0, $suspended->getConsumedValue(), 0.001);
		self::assertNull($suspended->getFireAt());
		$this->assertInvariants($suspended);
		self::assertNull($this->store->tasks['task-1']->getDueAt(), 'a suspended term projects no due date');
		self::assertSame('2026-10-04', $this->store->tasks['task-1']->getSuspendedUntil()->format('Y-m-d'));

		// Remaining is answerable while suspended, and the term is not overdue even past the original fire moment.
		$read = $this->service->describe(timer: $suspended, now: $start->modify('+70 days'));
		self::assertEqualsWithDelta(37.0, $read['remaining'], 0.001);
		self::assertFalse($read['overdue']);
		self::assertNull($read['overdueBy']);

		// The applicant responds on day 6 of the suspension.
		$resumed = $this->service->resume(decision: new TimerDecision(uuid: $uuid, reason: 'Aanvulling ontvangen'), act: new FlowTimerAct(actor: 'bob', now: $start->modify('+25 days')));
		self::assertSame(FlowTimer::STATE_ARMED, $resumed->getState());
		self::assertEqualsWithDelta(37.0, $this->service->describe(timer: $resumed, now: $start->modify('+25 days'))['remaining'], 0.001);
		self::assertSame($start->modify('+62 days')->format('Y-m-d H:i'), $resumed->getFireAt()->format('Y-m-d H:i'), '8 weeks minus 19 days, from the resume instant');
		self::assertSame(6 * 86400, $resumed->getSuspendedTotalSeconds());
		$this->assertInvariants($resumed);

		// Evidenced: actor, moment, reason and basis on both events.
		$history = $this->service->history(uuid: $uuid);
		self::assertSame([FlowTimerEvent::TYPE_ARMED, FlowTimerEvent::TYPE_SUSPENDED, FlowTimerEvent::TYPE_RESUMED], array_map(static fn (FlowTimerEvent $e): string => $e->getType(), $history));
		self::assertSame('bob', $history[1]->getActor());
		self::assertSame('Awb 4:15', $history[1]->getBasis());
		self::assertStringContainsString('Hersteltermijn', $history[1]->getReason());
		self::assertSame($start->modify('+19 days')->getTimestamp(), $history[1]->getCreated()->getTimestamp());
		self::assertSame('Aanvulling ontvangen', $history[2]->getReason());
		self::assertSame('bob', $history[2]->getActor());
		self::assertSame($start->modify('+25 days')->getTimestamp(), $history[2]->getCreated()->getTimestamp());
	}//end testAHersteltermijnPauseReturnsTheRemainderIntact()

	public function testABusinessDayTermSuspendedOverAWeekendKeepsItsBusinessDays(): void {
		$this->task();
		// Armed Monday 09:00 with 10 business days.
		$timer = $this->service->arm(config: $this->config(['sla' => ['value' => 10, 'unit' => 'businessDays'], 'anchorEventAt' => $this->at('2026-08-31 09:00')]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-08-31 09:00')));
		$uuid = (string)$timer->getUuid();
		$friday = $this->at('2026-09-04 17:00');
		$monday = $this->at('2026-09-07 09:00');

		$before = $this->service->describe(timer: $timer, now: $friday)['remaining'];
		$this->service->suspend(suspension: new TimerSuspension(uuid: $uuid, reason: 'weekend closure test'), act: new FlowTimerAct(actor: null, now: $friday));
		$resumed = $this->service->resume(decision: new TimerDecision(uuid: $uuid, reason: null), act: new FlowTimerAct(actor: null, now: $monday));
		$after = $this->service->describe(timer: $resumed, now: $monday)['remaining'];

		self::assertEqualsWithDelta($before, $after, 0.0001, 'the weekend consumed nothing');
		self::assertEqualsWithDelta(10 - (4 + (8 / 24)), $after, 0.0001, 'four full days and 8 hours of Friday ran');
		$this->assertInvariants($resumed);
	}//end testABusinessDayTermSuspendedOverAWeekendKeepsItsBusinessDays()

	public function testSuspendAndResumeRefuseTheWrongState(): void {
		$this->task();
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		try {
			$this->service->resume(decision: new TimerDecision(uuid: (string)$timer->getUuid(), reason: null), act: new FlowTimerAct(actor: null, now: new DateTimeImmutable()));
			self::fail('resumed a running timer');
		} catch (FlowTimerStateException $refused) {
			self::assertStringContainsString("'armed', not 'suspended'", $refused->getMessage());
		}

		try {
			$this->service->suspend(suspension: new TimerSuspension(uuid: (string)$timer->getUuid(), reason: '   '), act: new FlowTimerAct(actor: null, now: new DateTimeImmutable()));
			self::fail('suspended without a reason');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('non-empty reason', $refused->getMessage());
		}
	}//end testSuspendAndResumeRefuseTheWrongState()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#the-second-extension-is-refused
	 *
	 * @return void
	 */
	public function testTheSecondExtensionIsRefusedNamingTheBoundAndTheOverrideIsRecordedAsOne(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));
		$uuid = (string)$timer->getUuid();

		$extended = $this->service->extend(request: new TimerExtensionRequest(uuid: $uuid, amount: 7, unit: 'calendarDays', rationale: 'Verdaging: advies derde nodig'), act: new FlowTimerAct(actor: 'carol', now: $start->modify('+10 days')));
		self::assertSame(1, $extended->getExtensionCount());
		self::assertSame('2026-11-03 09:00', $extended->getFireAt()->format('Y-m-d H:i'));
		$this->assertInvariants($extended);
		$events = $this->service->history(uuid: $uuid);
		self::assertSame(FlowTimerEvent::TYPE_EXTENDED, $events[1]->getType());
		self::assertSame('Awb 4:14', $events[1]->getBasis());
		self::assertSame('2026-10-27', $events[1]->getPriorFireAt()->format('Y-m-d'));
		self::assertSame('2026-11-03', $events[1]->getNewFireAt()->format('Y-m-d'));

		try {
			$this->service->extend(request: new TimerExtensionRequest(uuid: $uuid, amount: 7, unit: 'calendarDays', rationale: 'nog een keer'), act: new FlowTimerAct(actor: 'carol', now: $start->modify('+11 days')));
			self::fail('a second extension went through the standard path');
		} catch (FlowTimerStateException $refused) {
			self::assertStringContainsString('extension bound of 1', $refused->getMessage());
		}

		self::assertSame('2026-11-03 09:00', $this->store->timers[$uuid]->getFireAt()->format('Y-m-d H:i'), 'the fire moment is unchanged');

		// Cross-unit extension: 2 business days on a calendar-day budget is 16 hours = 2/3 day.
		$overridden = $this->service->extendWithOverride(request: new TimerExtensionRequest(uuid: $uuid, amount: 2, unit: 'businessDays', rationale: 'Supervisor override'), act: new FlowTimerAct(actor: 'supervisor', now: $start->modify('+12 days')));
		self::assertSame(2, $overridden->getExtensionCount());
		self::assertEqualsWithDelta(63 + (16 / 24), $overridden->getBudgetValue(), 0.0001);
		self::assertSame('override', $this->service->history(uuid: $uuid)[2]->getBasis());
		$this->assertInvariants($overridden);

		try {
			$this->service->extendWithOverride(request: new TimerExtensionRequest(uuid: $uuid, amount: 1, unit: 'hours', rationale: ''), act: new FlowTimerAct(actor: 'supervisor', now: $start->modify('+12 days')));
			self::fail('extended without a rationale');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('non-empty rationale', $refused->getMessage());
		}

		try {
			$this->service->extendWithOverride(request: new TimerExtensionRequest(uuid: $uuid, amount: 1, unit: 'hours', rationale: 'x'), act: new FlowTimerAct(actor: '  ', now: $start->modify('+12 days')));
			self::fail('an override went through without an authorizing identity');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('authorizing identity', $refused->getMessage());
		}
	}//end testTheSecondExtensionIsRefusedNamingTheBoundAndTheOverrideIsRecordedAsOne()

	public function testAnExtensionRecordsItsActorReasonAndBasisAndRefusesANonPositiveAmountFirst(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));
		$uuid = (string)$timer->getUuid();

		try {
			$this->service->extend(request: new TimerExtensionRequest(uuid: $uuid, amount: -2, unit: 'no-such-unit', rationale: 'x'), act: new FlowTimerAct(actor: 'carol', now: $start->modify('+1 day')));
			self::fail('a negative extension went through');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('must be positive; got -2', $refused->getMessage(), 'the amount is refused before the unit is read');
		}

		$this->service->extend(request: new TimerExtensionRequest(uuid: $uuid, amount: 3, unit: 'calendarDays', rationale: 'Verdaging'), act: new FlowTimerAct(actor: 'carol', now: $start->modify('+2 days')));
		$this->service->extendWithOverride(request: new TimerExtensionRequest(uuid: $uuid, amount: 4, unit: 'hours', rationale: 'Override'), act: new FlowTimerAct(actor: 'supervisor', now: $start->modify('+3 days')));
		$events = $this->service->history(uuid: $uuid);
		self::assertSame([FlowTimerEvent::TYPE_EXTENDED, 'carol', 'Verdaging (+3 calendarDays)', 'Awb 4:14'], [$events[1]->getType(), $events[1]->getActor(), $events[1]->getReason(), $events[1]->getBasis()]);
		self::assertSame([FlowTimerEvent::TYPE_EXTENDED, 'supervisor', 'Override (+4 hours)', 'override'], [$events[2]->getType(), $events[2]->getActor(), $events[2]->getReason(), $events[2]->getBasis()]);
		self::assertSame(2, $this->store->timers[$uuid]->getExtensionCount());
	}//end testAnExtensionRecordsItsActorReasonAndBasisAndRefusesANonPositiveAmountFirst()

	/**
	 * A rolling timer due Tuesday 25 April 2028, extended by two calendar days onto Koningsdag (Thursday 27 April), rolls to Friday 28 April.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-an-extension-that-lands-on-koningsdag-rolls
	 * @e2e flow-business-timers::an-extension-that-lands-on-koningsdag-rolls
	 *
	 * @return void
	 */
	public function testAnExtensionThatLandsOnKoningsdagRolls(): void {
		$this->task();
		$start = $this->at('2028-02-29 09:00');
		$timer = $this->service->arm(
			config: $this->config(['sla' => ['value' => 56, 'unit' => 'calendarDays', 'rollToWorkingDay' => 'next'], 'anchorEventAt' => $start]),
			act: FlowTimerAct::of(actor: 'alice', now: $start)
		);
		self::assertSame('2028-04-25 09:00 Tuesday', $timer->getFireAt()->setTimezone($this->tz)->format('Y-m-d H:i l'));
		$uuid = (string)$timer->getUuid();

		$extended = $this->service->extend(
			request: new TimerExtensionRequest(uuid: $uuid, amount: 2, unit: 'calendarDays', rationale: 'Verdaging'),
			act: new FlowTimerAct(actor: 'carol', now: $start->modify('+1 day'))
		);

		self::assertSame('2028-04-28 09:00 Friday', $extended->getFireAt()->setTimezone($this->tz)->format('Y-m-d H:i l'));
		$event = $this->service->history(uuid: $uuid)[1];
		self::assertSame(FlowTimerEvent::TYPE_EXTENDED, $event->getType());
		self::assertSame('2028-04-27', $event->getUnrolledAt()->setTimezone($this->tz)->format('Y-m-d'));
		$this->assertInvariants($extended);
	}//end testAnExtensionThatLandsOnKoningsdagRolls()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#extending-after-expiry-is-refused
	 *
	 * @return void
	 */
	public function testExtendingAfterExpiryIsRefusedAndTheBreachStays(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'error', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$uuid = (string)$timer->getUuid();

		// Past the fire moment but not yet swept: refused because the term has run out.
		try {
			$this->service->extend(request: new TimerExtensionRequest(uuid: $uuid, amount: 1, unit: 'calendarDays', rationale: 'te laat'), act: new FlowTimerAct(actor: null, now: $start->modify('+57 days')));
			self::fail('extended a term that had run out');
		} catch (FlowTimerStateException $refused) {
			self::assertStringContainsString('has passed', $refused->getMessage());
		}

		self::assertTrue($this->service->fireExpiry(timer: $this->store->timers[$uuid], now: $start->modify('+57 days')));
		self::assertTrue($this->store->timers[$uuid]->getBreached());
		try {
			$this->service->extend(request: new TimerExtensionRequest(uuid: $uuid, amount: 1, unit: 'calendarDays', rationale: 'te laat'), act: new FlowTimerAct(actor: null, now: $start->modify('+58 days')));
			self::fail('extended a fired timer');
		} catch (FlowTimerStateException $refused) {
			self::assertStringContainsString("its state is 'fired'", $refused->getMessage());
		}

		self::assertTrue($this->store->timers[$uuid]->getBreached(), 'the recorded breach remains recorded');
		self::assertSame(FlowTimerEvent::TYPE_BREACHED, $this->service->history(uuid: $uuid)[1]->getType());
	}//end testExtendingAfterExpiryIsRefusedAndTheBreachStays()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#a-moved-window-supersedes-the-timer
	 *
	 * @return void
	 */
	public function testAMovedAnchorSupersedesTheTimerAndInheritsOnlyTheRungsStillInThePast(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));
		$uuid = (string)$timer->getUuid();

		// Day 50: the 14-day and 7-day rungs have both fired.
		self::assertSame(2, $this->service->fireRungs(timer: $this->store->timers[$uuid], now: $start->modify('+50 days')));
		self::assertCount(2, $this->store->fires);

		// The window is extended by 3 days: the anchoring event moves.
		$successor = $this->service->supersede(move: new TimerAnchorMove(uuid: $uuid, anchorEventAt: $start->modify('+3 days')), change: new TimerChange(reason: 'Bezwaartermijn verlengd', actor: 'carol', now: $start->modify('+50 days')));
		$prior = $this->store->timers[$uuid];

		self::assertSame(FlowTimer::STATE_SUPERSEDED, $prior->getState());
		self::assertNull($prior->getFireAt());
		self::assertSame($uuid, $successor->getSupersedesUuid());
		self::assertSame('2026-09-04 09:00', $successor->getAnchorAt()->format('Y-m-d H:i'));
		self::assertSame('2026-10-30 09:00', $successor->getFireAt()->format('Y-m-d H:i'));
		$this->assertInvariants($successor);

		// The 14-day rung (16 Oct) is still in the past under the new deadline: inherited.
		// The 7-day rung (23 Oct) moved back into the future: NOT inherited, it fires again legitimately.
		$inherited = array_filter($this->store->fires, static fn ($f): bool => $f->getTimerUuid() === $successor->getUuid());
		self::assertCount(1, $inherited);
		$row = array_values($inherited)[0];
		self::assertSame('preBreach:14:calendarDays', $row->getRungKey());
		self::assertTrue($row->getInherited());
		self::assertSame('2026-10-23 09:00', $successor->getNextRungAt()->format('Y-m-d H:i'));

		// The superseded row never fires: no scan returns it.
		$mapper = $this->store->timerMapper();
		self::assertSame([], $mapper->findDueExpiries(now: $start->modify('+400 days'), limit: 100));
		self::assertSame([$successor], $mapper->findDueRungs(now: $start->modify('+400 days'), limit: 100));
		self::assertSame(FlowTimerEvent::TYPE_SUPERSEDED, $this->service->history(uuid: $uuid)[1]->getType());
	}//end testAMovedAnchorSupersedesTheTimerAndInheritsOnlyTheRungsStillInThePast()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#completing-the-work-cancels-the-deadline
	 *
	 * @return void
	 */
	public function testCompletingTheWorkCancelsBothTimersAndRaisesNothing(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$due = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));
		$expiry = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip', 'sla' => ['value' => 70, 'unit' => 'calendarDays']]), act: FlowTimerAct::of(actor: null, now: $start));
		self::assertSame('2026-11-10 09:00', $this->store->tasks['task-1']->getExpiresAt()->format('Y-m-d H:i'));

		$cancelled = $this->service->cancelForSubject(subject: new TimerSubjectRef(type: 'task', uuid: 'task-1'), change: new TimerChange(reason: "Task 'task-1' reached terminal state 'completed'.", actor: 'task:task-1', now: $start->modify('+10 days')));
		self::assertSame(2, $cancelled);
		foreach ([$due, $expiry] as $timer) {
			$row = $this->store->timers[(string)$timer->getUuid()];
			self::assertSame(FlowTimer::STATE_CANCELLED, $row->getState());
			self::assertStringContainsString('completed', (string)$row->getCancelReason());
			self::assertNotNull($row->getCancelledAt());
			self::assertNull($row->getFireAt());
		}

		self::assertNull($this->store->tasks['task-1']->getDueAt());
		self::assertNull($this->store->tasks['task-1']->getExpiresAt());
		self::assertSame(0, $this->service->cancelForSubject(subject: new TimerSubjectRef(type: 'task', uuid: 'task-1'), change: new TimerChange(reason: 'again')), 'idempotent');

		// Long after both would have been due: nothing is selected, nothing raised, nothing applied.
		$mapper = $this->store->timerMapper();
		$later = $start->modify('+200 days');
		self::assertSame([], $mapper->findDueExpiries(now: $later, limit: 10));
		self::assertSame([], $mapper->findDueRungs(now: $later, limit: 10));
		self::assertSame([], $this->dispatched);
		$this->taskService->expects(self::never())->method('applyTimerOutcome');
		self::assertCount(4, array_filter($this->store->events, static fn (FlowTimerEvent $e): bool => $e->getType() === FlowTimerEvent::TYPE_CANCELLED || $e->getType() === FlowTimerEvent::TYPE_ARMED));
	}//end testCompletingTheWorkCancelsBothTimersAndRaisesNothing()

	/**
	 * A `wettelijk` expiry that fired as breached keeps its breach when the
	 * task is completed afterwards: completion cancels only what is still armed.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#scenario-a-statutory-breach-outlives-completion
	 *
	 * @return void
	 */
	public function testAStatutoryBreachOutlivesCompletion(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$uuid = (string)$timer->getUuid();
		$this->taskService->method('applyTimerOutcome')->willReturnCallback(fn (string $taskUuid): Task => $this->store->tasks[$taskUuid]);

		self::assertTrue($this->service->fireExpiry(timer: $this->store->timers[$uuid], now: $start->modify('+57 days')));
		self::assertTrue($this->store->timers[$uuid]->getBreached());

		$cancelled = $this->service->cancelForSubject(subject: new TimerSubjectRef(type: 'task', uuid: 'task-1'), change: new TimerChange(reason: "Task 'task-1' reached terminal state 'completed'.", actor: 'task:task-1', now: $start->modify('+60 days')));

		self::assertSame(0, $cancelled, 'a fired timer is not cancelled by completion');
		$row = $this->store->timers[$uuid];
		self::assertSame(FlowTimer::STATE_FIRED, $row->getState());
		self::assertTrue($row->getBreached(), 'the breach record remains');
		self::assertNull($row->getCancelledAt());
		$types = array_map(static fn (FlowTimerEvent $e): string => (string)$e->getType(), $this->service->history(uuid: $uuid));
		self::assertContains(FlowTimerEvent::TYPE_BREACHED, $types);
		self::assertNotContains(FlowTimerEvent::TYPE_CANCELLED, $types);
	}//end testAStatutoryBreachOutlivesCompletion()

	public function testARunTerminalityCancelsSubjectAndProvenanceTimers(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$this->service->arm(config: $this->config(['runUuid' => 'run-1']), act: FlowTimerAct::of(actor: null, now: $start));
		$this->service->arm(config: $this->config(['subjectType' => 'run', 'subjectUuid' => 'run-1']), act: FlowTimerAct::of(actor: null, now: $start));
		$this->service->arm(config: $this->config(['subjectType' => 'object', 'subjectUuid' => 'o-1']), act: FlowTimerAct::of(actor: null, now: $start));

		self::assertSame(2, $this->service->cancelForRun(runUuid: 'run-1', change: new TimerChange(reason: 'run failed', actor: 'flow-run:run-1', now: $start)));
		self::assertSame(0, $this->service->cancelForRun(runUuid: '', change: new TimerChange(reason: 'x')));
		self::assertCount(1, array_filter($this->store->timers, static fn (FlowTimer $t): bool => $t->getState() === FlowTimer::STATE_ARMED));
	}//end testARunTerminalityCancelsSubjectAndProvenanceTimers()

	public function testTheFourExpiryOutcomesAreAppliedAsDistinctNamedTaskActions(): void {
		$start = $this->at('2026-09-01 09:00');
		$applied = [];
		$this->taskService->method('applyTimerOutcome')->willReturnCallback(
			function (string $uuid, TimerOutcome $timer) use (&$applied): Task {
				$outcome = $timer->outcome;
				$source  = $timer->trigger->source;
				$reason  = $timer->trigger->reason;
				$applied[$uuid] = [$outcome, $source];

				return $this->store->tasks[$uuid];
			}
		);

		$outcomes = ['skip', 'error', 'dead_letter', 'transition:approve'];
		foreach ($outcomes as $index => $outcome) {
			$this->task(uuid: 'task-' . $index);
			$this->service->arm(config: $this->config(['subjectUuid' => 'task-' . $index, 'purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => $outcome, 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		}

		$due = $this->store->timerMapper()->findDueExpiries(now: $start->modify('+57 days'), limit: 10);
		self::assertCount(4, $due);
		foreach ($due as $timer) {
			self::assertTrue($this->service->fireExpiry(timer: $timer, now: $start->modify('+57 days')));
		}

		self::assertSame(
			['task-0' => 'skip', 'task-1' => 'error', 'task-2' => 'dead_letter', 'task-3' => 'transition:approve'],
			array_map(static fn (array $pair): string => $pair[0], $applied),
			'each outcome reaches the task service by its own name'
		);
		self::assertCount(4, array_unique(array_map(static fn (FlowTimerFiredEvent $e): string => $e->getTransition(), $this->dispatched)));
		foreach ($applied as $pair) {
			self::assertStringStartsWith('flow-timer:', $pair[1], 'the audit names the timer as actor');
		}
	}//end testTheFourExpiryOutcomesAreAppliedAsDistinctNamedTaskActions()

	/**
	 * A lifecycle timer on an object fires once its date passes and moves the object
	 * through its transition; before the date the sweep leaves it alone.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	public function testAnExpiredLifecycleTimerMovesItsObjectAndNotATask(): void {
		$this->objectOutcome = $this->createMock(LifecycleTimerOutcome::class);
		$this->objectOutcome->method('appliesTo')->willReturn(true);
		$this->service = $this->buildService();
		$start = $this->at('2026-09-01 09:00');

		$this->service->arm(
			config: $this->config([
				'subjectType' => 'object',
				'subjectUuid' => 'round-1',
				'purpose' => 'expiry',
				'legalEffect' => 'none',
				'onExpiry' => 'transition:close-booking',
				'ladder' => null,
				'sla' => ['value' => 14, 'unit' => 'calendarDays'],
			]),
			act: FlowTimerAct::lifecycle(now: $start)
		);

		self::assertSame([], $this->store->timerMapper()->findDueExpiries(now: $start->modify('+13 days'), limit: 10), 'a date in the future leaves the object alone');

		$this->taskService->expects(self::never())->method('applyTimerOutcome');
		$this->objectOutcome->expects(self::once())
			->method('apply')
			->with(self::callback(static fn (FlowTimer $timer): bool => $timer->getSubjectUuid() === 'round-1'
				&& $timer->getOnExpiry() === 'transition:close-booking'))
			->willReturn(true);

		$due = $this->store->timerMapper()->findDueExpiries(now: $start->modify('+15 days'), limit: 10);
		self::assertCount(1, $due);
		self::assertTrue($this->service->fireExpiry(timer: $due[0], now: $start->modify('+15 days')));
	}//end testAnExpiredLifecycleTimerMovesItsObjectAndNotATask()

	/**
	 * cancelTimer() cancels exactly one open timer with its reason and leaves the subject's others armed;
	 * a second call on the same timer changes nothing.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function testCancelTimerCancelsOneTimerAndLeavesTheOthers(): void {
		$start = $this->at('2026-09-01 09:00');
		$config = [
			'subjectType' => 'object',
			'subjectUuid' => 'round-1',
			'purpose' => 'expiry',
			'legalEffect' => 'none',
			'ladder' => null,
			'sla' => ['value' => 14, 'unit' => 'calendarDays'],
		];
		$first = $this->service->arm(config: $this->config(array_merge($config, ['onExpiry' => 'transition:close-booking'])), act: FlowTimerAct::lifecycle(now: $start));
		$second = $this->service->arm(config: $this->config(array_merge($config, ['onExpiry' => 'transition:archive'])), act: FlowTimerAct::lifecycle(now: $start));

		$change = new TimerChange(reason: 'fallback reason', actor: FlowTimerAct::ACTOR_LIFECYCLE, now: $start->modify('+1 day'));
		self::assertTrue($this->service->cancelTimer(new TimerDecision(uuid: (string)$first->getUuid(), reason: 'The object left the source state.'), $change));
		self::assertFalse($this->service->cancelTimer(new TimerDecision(uuid: (string)$first->getUuid(), reason: null), $change), 'a cancelled timer stays as it is');

		$cancelled = $this->store->timerMapper()->findByUuid((string)$first->getUuid());
		self::assertSame(FlowTimer::STATE_CANCELLED, $cancelled->getState());
		self::assertSame('The object left the source state.', $cancelled->getCancelReason());
		self::assertNull($cancelled->getFireAt());
		self::assertSame(FlowTimer::STATE_ARMED, $this->store->timerMapper()->findByUuid((string)$second->getUuid())->getState());
	}//end testCancelTimerCancelsOneTimerAndLeavesTheOthers()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#passing-the-due-date-does-not-close-the-work
	 *
	 * @return void
	 */
	public function testADueTimerPastItsMomentStaysArmedAndIsOverdueOnRead(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));
		$later = $start->modify('+60 days');

		self::assertSame([], $this->store->timerMapper()->findDueExpiries(now: $later, limit: 10), 'a due timer is never an expiry');
		$read = $this->service->describe(timer: $timer, now: $later);
		self::assertTrue($read['overdue']);
		self::assertEqualsWithDelta(4.0, $read['overdueBy'], 0.001);
		self::assertEqualsWithDelta(-4.0, $read['remaining'], 0.001);
		self::assertSame(FlowTimer::STATE_ARMED, $read['state']);
		// The work stays open: the task's state was never touched.
		self::assertSame(Task::STATE_ACTIVE, $this->store->tasks['task-1']->getState());
	}//end testADueTimerPastItsMomentStaysArmedAndIsOverdueOnRead()

	public function testASixWeekTimerSurvivesARestartAndFiresExactlyOnce(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip', 'sla' => ['value' => 42, 'unit' => 'calendarDays'], 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$this->taskService->method('applyTimerOutcome')->willReturnCallback(fn (string $uuid): Task => $this->store->tasks[$uuid]);

		// Before the moment: nothing to do.
		self::assertSame([], $this->store->timerMapper()->findDueExpiries(now: $start->modify('+41 days'), limit: 10));

		// "Restart": a fresh service over the same rows, first sweep after the moment.
		$this->service = $this->buildService();
		$due = $this->store->timerMapper()->findDueExpiries(now: $start->modify('+43 days'), limit: 10);
		self::assertCount(1, $due);
		self::assertTrue($this->service->fireExpiry(timer: $due[0], now: $start->modify('+43 days')));

		// Every later sweep: the row is fired, the scan is empty, a stale copy cannot re-fire it.
		self::assertSame([], $this->store->timerMapper()->findDueExpiries(now: $start->modify('+44 days'), limit: 10));
		self::assertFalse($this->service->fireExpiry(timer: $due[0], now: $start->modify('+44 days')), 'the conditional claim lost');
		self::assertCount(1, $this->dispatched);
	}//end testASixWeekTimerSurvivesARestartAndFiresExactlyOnce()

	public function testTwoOverlappingPassesFireAnExpiryOnce(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'error', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$this->taskService->expects(self::once())->method('applyTimerOutcome')->willReturn($this->store->tasks['task-1']);

		// Both passes read the same armed row before either claims it.
		$copyA = $this->store->timerMapper()->findDueExpiries(now: $start->modify('+57 days'), limit: 10)[0];
		$copyB = clone $copyA;
		self::assertTrue($this->service->fireExpiry(timer: $copyA, now: $start->modify('+57 days')));
		self::assertFalse($this->service->fireExpiry(timer: $copyB, now: $start->modify('+57 days')));
		self::assertCount(1, $this->dispatched);
		self::assertSame(FlowTimer::STATE_FIRED, $this->store->timers[(string)$timer->getUuid()]->getState());
	}//end testTwoOverlappingPassesFireAnExpiryOnce()

	public function testATaskClosedConcurrentlyIsNothingToDo(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'error', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$this->taskService->method('applyTimerOutcome')->willThrowException(new TaskConflictException('closed concurrently'));
		self::assertTrue($this->service->fireExpiry(timer: $timer, now: $start->modify('+57 days')));
		self::assertSame(FlowTimer::STATE_FIRED, $timer->getState());
	}//end testATaskClosedConcurrentlyIsNothingToDo()

	public function testADowntimeGapFiresTheSkippedRungsInOrderOnceEachAndAddressesTheGroup(): void {
		$this->task(performerType: Task::PERFORMER_GROUP, assignee: 'vergunningen');
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));

		// Deadline 5 days away, nothing fired yet: the 14-day and 7-day rungs both fire, in ladder order.
		$now = $start->modify('+51 days');
		self::assertSame([$timer], $this->store->timerMapper()->findDueRungs(now: $now, limit: 10));
		self::assertSame(2, $this->service->fireRungs(timer: $timer, now: $now));
		self::assertSame(
			['escalation:preBreach:14:calendarDays', 'escalation:preBreach:7:calendarDays'],
			array_map(static fn (FlowTimerFiredEvent $e): string => $e->getTransition(), $this->dispatched)
		);
		self::assertSame([['type' => 'group', 'id' => 'vergunningen', 'role' => 'handler']], $this->dispatched[0]->getRecipients(), 'the group path');
		self::assertSame('low', $this->dispatched[0]->getPriority());
		self::assertSame('termijn-7d', $this->dispatched[1]->getMessage());
		self::assertSame(
			expected: ['preBreach', 'preBreach'],
			actual: array_map(callback: static fn (FlowTimerFiredEvent $e): ?string => $e->getRungTrigger(), array: $this->dispatched),
			message: 'the fired event names the rung trigger, which a custom key cannot (flow-task-inbox-projections 7.1)'
		);
		self::assertSame(['handler', 'teamleader'], $this->store->fires[1]->getRecipientRoles());
		self::assertSame('2026-10-25 09:00', $timer->getNextRungAt()->format('Y-m-d H:i'), 'next: the 2-day rung');
		$this->assertInvariants($timer);

		// The daily sweep does not repeat a rung.
		self::assertSame(0, $this->service->fireRungs(timer: $timer, now: $now->modify('+1 day')));
		self::assertCount(2, $this->dispatched);

		// Two concurrent passes on the 2-day rung: one claim wins.
		$rungDay = $start->modify('+54 days');
		$copy = clone $timer;
		self::assertSame(1, $this->service->fireRungs(timer: $timer, now: $rungDay));
		self::assertSame(0, $this->service->fireRungs(timer: $copy, now: $rungDay));
		self::assertCount(3, $this->dispatched);
		self::assertCount(3, $this->store->fires, 'one ledger row per rung, decided by the unique key');
	}//end testADowntimeGapFiresTheSkippedRungsInOrderOnceEachAndAddressesTheGroup()

	public function testARungAnotherPassClaimsMidSweepIsSkippedNotFiredTwice(): void {
		$this->task(performerType: Task::PERFORMER_GROUP, assignee: 'vergunningen');
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $start));

		// Both the 14-day and the 7-day rung are due; while this pass fires the first, another pass claims the second.
		$this->onDispatch = function (object $event) use ($timer): void {
			$this->onDispatch = null;
			$theirs = new FlowTimerFire();
			$theirs->setTimerUuid((string)$timer->getUuid());
			$theirs->setRungKey('preBreach:7:calendarDays');
			$theirs->setInherited(false);
			self::assertNotNull($this->store->fireMapper()->claim(fire: $theirs));
		};

		self::assertSame(1, $this->service->fireRungs(timer: $timer, now: $start->modify('+51 days')));
		self::assertSame(
			['escalation:preBreach:14:calendarDays'],
			array_map(static fn (FlowTimerFiredEvent $e): string => $e->getTransition(), $this->dispatched)
		);
		self::assertCount(2, $this->store->fires, 'one ledger row per rung, the second one theirs');
		self::assertSame('2026-10-25 09:00', $timer->getNextRungAt()->format('Y-m-d H:i'), 'their rung counts as fired: next is the 2-day rung');
	}//end testARungAnotherPassClaimsMidSweepIsSkippedNotFiredTwice()

	public function testTheOrganisationCalendarIsResolvedWhenTheTimerNamesNone(): void {
		// The seeded example-organisation calendar has 7 working hours and a local closure on 2026-10-05.
		$org = $this->calendars->resolve(calendarSlug: null, organisation: '00000000-0000-0000-0000-000000000000');
		self::assertSame('example-organisation', $org->getSlug());
		self::assertSame(7.0, $org->getHoursPerWorkingDay());
		self::assertFalse($org->isWorkingDay($this->at('2026-10-05 10:00')));

		self::assertSame(WorkingCalendar::DEFAULT_SLUG, $this->calendars->resolve(calendarSlug: null, organisation: 'unknown-org')->getSlug());
		self::assertSame(WorkingCalendar::DEFAULT_SLUG, $this->calendars->resolve(calendarSlug: null, organisation: null)->getSlug());
		self::assertSame('example-organisation', $this->calendars->resolve(calendarSlug: 'example-organisation', organisation: null)->getSlug());
		$this->calendars->reset();
		self::assertSame(WorkingCalendar::DEFAULT_SLUG, $this->calendars->resolve(calendarSlug: null, organisation: null)->getSlug());
	}//end testTheOrganisationCalendarIsResolvedWhenTheTimerNamesNone()

	public function testAnchorDatesArriveAsStringsOrDateTimesAndBadOnesAreNamed(): void {
		$this->task();
		$timer = $this->service->arm(config: $this->config([
				'anchorEventAt' => '2026-09-01T09:00:00+02:00',
				'title' => 'Beslistermijn',
				'metadata' => ['basis' => 'Awb 4:13'],
				'ladder' => null,
			]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		self::assertSame('Beslistermijn', $timer->getTitle());
		self::assertSame(['basis' => 'Awb 4:13'], $timer->getMetadata());
		self::assertSame('2026-09-01 09:00', $timer->getAnchorAt()->format('Y-m-d H:i'));

		foreach ([['anchorEventAt' => 'not-a-date'], ['anchorEventAt' => 42], ['anchorOffset' => 'three'], ['anchorOffset' => 1, 'anchorOffsetUnit' => 'weeks']] as $bad) {
			try {
				$this->service->arm(config: $this->config($bad + ['ladder' => null]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
				self::fail('accepted ' . json_encode($bad));
			} catch (FlowTimerValidationException $refused) {
				self::assertNotSame('', $refused->getMessage());
			}
		}
	}//end testAnchorDatesArriveAsStringsOrDateTimesAndBadOnesAreNamed()

	public function testATerminalTimerCannotBeSuperseded(): void {
		$this->task();
		$timer = $this->service->arm(config: $this->config(['ladder' => null]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		$this->service->cancelForSubject(subject: new TimerSubjectRef(type: 'task', uuid: 'task-1'), change: new TimerChange(reason: 'done', now: $this->at('2026-09-02 09:00')));
		$this->expectException(FlowTimerStateException::class);
		$this->expectExceptionMessage("cannot be superseded: its state is 'cancelled'");
		$this->service->supersede(move: new TimerAnchorMove(uuid: (string)$timer->getUuid(), anchorEventAt: $this->at('2026-09-03 09:00')), change: new TimerChange(reason: 'moved', now: $this->at('2026-09-02 10:00')));
	}//end testATerminalTimerCannotBeSuperseded()

	public function testAnAbsentTaskSubjectIsLoggedNotFatal(): void {
		// No task row exists for this subject: arming still works (the store is
		// subject-agnostic), the projection warns, the expiry outcome warns.
		$timer = $this->service->arm(config: $this->config(['subjectUuid' => 'task-gone', 'purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		$this->taskService->expects(self::once())->method('applyTimerOutcome')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		self::assertTrue($this->service->fireExpiry(timer: $timer, now: $this->at('2026-10-28 09:00')));
		self::assertSame(FlowTimer::STATE_FIRED, $timer->getState());
	}//end testAnAbsentTaskSubjectIsLoggedNotFatal()

	public function testRungsFireOnlyOnAnArmedTimerWithAFireMoment(): void {
		$this->task();
		$timer = $this->service->arm(config: $this->config(), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		$this->service->suspend(suspension: new TimerSuspension(uuid: (string)$timer->getUuid(), reason: 'pauze'), act: new FlowTimerAct(actor: null, now: $this->at('2026-09-02 09:00')));
		self::assertSame(0, $this->service->fireRungs(timer: $this->store->timers[(string)$timer->getUuid()], now: $this->at('2026-12-01 09:00')), 'a suspended timer neither fires nor escalates');
		self::assertSame([], $this->dispatched);
	}//end testRungsFireOnlyOnAnArmedTimerWithAFireMoment()

	public function testTheRemainingBuildRefusalsAreNamed(): void {
		$this->task();
		$cases = [
			['subjectType' => 'invoice'],
			['subjectUuid' => '  '],
			['purpose' => 'someday'],
			['legalEffect' => 'contractueel'],
		];
		foreach ($cases as $bad) {
			try {
				$this->service->arm(config: $this->config($bad + ['ladder' => null]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
				self::fail('accepted ' . json_encode($bad));
			} catch (FlowTimerValidationException $refused) {
				self::assertNotSame('', $refused->getMessage());
			}
		}

		try {
			$this->service->extend(request: new TimerExtensionRequest(uuid: 'missing', amount: 0, unit: 'hours', rationale: 'x'), act: new FlowTimerAct(actor: null, now: new DateTimeImmutable()));
			self::fail('accepted a zero extension');
		} catch (\OCP\AppFramework\Db\DoesNotExistException) {
			// The uuid is read first; the amount guard needs a real timer.
		}

		$timer = $this->service->arm(config: $this->config(['ladder' => null]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		try {
			$this->service->extend(request: new TimerExtensionRequest(uuid: (string)$timer->getUuid(), amount: 0, unit: 'hours', rationale: 'x'), act: new FlowTimerAct(actor: null, now: $this->at('2026-09-02 09:00')));
			self::fail('accepted a zero extension');
		} catch (FlowTimerValidationException $refused) {
			self::assertStringContainsString('must be positive', $refused->getMessage());
		}

		try {
			$this->service->suspend(suspension: new TimerSuspension(uuid: (string)$timer->getUuid(), reason: 'twice'), act: new FlowTimerAct(actor: null, now: $this->at('2026-09-02 09:00')));
			$this->service->suspend(suspension: new TimerSuspension(uuid: (string)$timer->getUuid(), reason: 'twice'), act: new FlowTimerAct(actor: null, now: $this->at('2026-09-03 09:00')));
			self::fail('suspended a suspended timer');
		} catch (FlowTimerStateException $refused) {
			self::assertStringContainsString("'suspended', not 'armed'", $refused->getMessage());
		}
	}//end testTheRemainingBuildRefusalsAreNamed()

	public function testAnAnchorlessTimerRunsFromNow(): void {
		$this->task();
		$config = $this->config(['ladder' => null]);
		unset($config['anchorEventAt']);
		$timer = $this->service->arm(config: $config, act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		self::assertSame('2026-09-01 09:00', $timer->getAnchorAt()->format('Y-m-d H:i'));
	}//end testAnAnchorlessTimerRunsFromNow()

	/**
	 * A non-enforcing expiry timer applies the task's own declared onTimeout.
	 *
	 * @spec openspec/specs/task-expiry-and-outcomes/spec.md#scenario-the-tasks-behaviour-applies-when-the-timer-cannot-enforce
	 *
	 * @return void
	 */
	public function testANonEnforcingExpiryFallsBackToTheTasksDeclaredTimeout(): void {
		// A servicenorm expiry timer may not carry onExpiry (only wettelijk
		// enforces), but the SUBJECT TASK declares its own onTimeout — the
		// task's contract applies when the timer fires
		// (task-expiry-and-outcomes D-4).
		$task = $this->task();
		$task->setOnTimeout('error');
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'servicenorm', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));

		$applied = [];
		$this->taskService->method('applyTimerOutcome')->willReturnCallback(
			function (string $uuid, TimerOutcome $timer) use (&$applied): Task {
				$outcome = $timer->outcome;
				$source  = $timer->trigger->source;
				$reason  = $timer->trigger->reason;
				$applied[] = [$uuid, $outcome, $reason];

				return $this->store->tasks[$uuid];
			}
		);

		self::assertTrue($this->service->fireExpiry(timer: $timer, now: $start->modify('+57 days')));
		self::assertSame([['task-1', 'error']], array_map(static fn (array $row): array => [$row[0], $row[1]], $applied));
		self::assertStringContainsString('task-declared onTimeout', $applied[0][2]);
	}//end testANonEnforcingExpiryFallsBackToTheTasksDeclaredTimeout()

	public function testANonEnforcingExpiryWithNoDeclaredTimeoutAppliesNothing(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$timer = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'servicenorm', 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));

		$this->taskService->expects(self::never())->method('applyTimerOutcome');
		self::assertTrue($this->service->fireExpiry(timer: $timer, now: $start->modify('+57 days')));
	}//end testANonEnforcingExpiryWithNoDeclaredTimeoutAppliesNothing()

	public function testANonTaskSubjectEnforcesNothingAndEscalatesToRoles(): void {
		// An enforcing timer on an OBJECT subject fires and records, but no
		// task action is applied and the rung recipients stay role descriptors.
		$timer = $this->service->arm(config: $this->config(['subjectType' => 'object', 'subjectUuid' => 'o-1', 'purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip']), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		$this->taskService->expects(self::never())->method('applyTimerOutcome');
		self::assertSame(1, $this->service->fireRungs(timer: $timer, now: $this->at('2026-10-14 09:00')), 'the 14-day rung');
		self::assertSame([['type' => 'role', 'id' => 'handler', 'role' => 'handler']], $this->dispatched[0]->getRecipients());
		self::assertTrue($this->service->fireExpiry(timer: $timer, now: $this->at('2026-10-28 09:00')));
	}//end testANonTaskSubjectEnforcesNothingAndEscalatesToRoles()

	public function testAFailingWriteRollsTheOperationBack(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('rollBack');
		$db->expects(self::never())->method('commit');
		$events = $this->createMock(\OCA\OpenRegister\Db\FlowTimerEventMapper::class);
		$events->method('insert')->willThrowException(new \RuntimeException('event table gone'));
		$definitions = $this->createMock(FlowTimerDefinitionStore::class);
		$definitions->method('calendars')->willReturn(self::calendars());
		$definitions->method('ladders')->willReturn([]);
		$calendars = new WorkingCalendarService(definitions: $definitions);
		$service = new FlowTimerService(
			storage: new FlowTimerStorage(timers: $this->store->timerMapper(), fires: $this->store->fireMapper(), events: $events, db: $db),
			subjects: new FlowTimerSubjects(tasks: $this->store->taskMapper(), taskService: $this->taskService, dispatcher: $this->createMock(IEventDispatcher::class)),
			arithmetic: new FlowTimerArithmetic(
				calendars: $calendars,
				calculator: $this->calculator,
				ladder: new EscalationLadderService(definitions: $definitions, calculator: $this->calculator)
			),
			logger: new NullLogger()
		);
		$this->expectException(\RuntimeException::class);
		$service->arm(config: $this->config(['ladder' => null]), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
	}//end testAFailingWriteRollsTheOperationBack()

	public function testAMapperHandingBackAClosedTimerIsSkippedDefensively(): void {
		$closed = new FlowTimer();
		$closed->setUuid('t-closed');
		$closed->setState(FlowTimer::STATE_FIRED);
		$timers = $this->createMock(\OCA\OpenRegister\Db\FlowTimerMapper::class);
		$timers->method('findBySubject')->willReturn([$closed]);
		$timers->expects(self::never())->method('update');
		$definitions = $this->createMock(FlowTimerDefinitionStore::class);
		$definitions->method('calendars')->willReturn(self::calendars());
		$definitions->method('ladders')->willReturn([]);
		$service = new FlowTimerService(
			storage: new FlowTimerStorage(timers: $timers, fires: $this->store->fireMapper(), events: $this->store->eventMapper(), db: $this->createMock(IDBConnection::class)),
			subjects: new FlowTimerSubjects(tasks: $this->store->taskMapper(), taskService: $this->taskService, dispatcher: $this->createMock(IEventDispatcher::class)),
			arithmetic: new FlowTimerArithmetic(
				calendars: new WorkingCalendarService(definitions: $definitions),
				calculator: $this->calculator,
				ladder: new EscalationLadderService(definitions: $definitions, calculator: $this->calculator)
			),
			logger: new NullLogger()
		);
		self::assertSame(0, $service->cancelForSubject(subject: new TimerSubjectRef(type: 'task', uuid: 't'), change: new TimerChange(reason: 'r')));
	}//end testAMapperHandingBackAClosedTimerIsSkippedDefensively()

	public function testARungFireOnAnAbsentTaskFallsBackToRoleDescriptors(): void {
		$timer = $this->service->arm(config: $this->config(['subjectUuid' => 'task-gone']), act: FlowTimerAct::of(actor: null, now: $this->at('2026-09-01 09:00')));
		self::assertSame(1, $this->service->fireRungs(timer: $timer, now: $this->at('2026-10-14 09:00')));
		self::assertSame('role', $this->dispatched[0]->getRecipients()[0]['type'], 'no task to resolve the handler against');
	}//end testARungFireOnAnAbsentTaskFallsBackToRoleDescriptors()

	/**
	 * @spec openspec/specs/flow-business-timers/spec.md#three-deadlines-on-one-subject
	 *
	 * @return void
	 */
	public function testASubjectMayCarryThreeDeadlinesWithDifferentMomentsIndependently(): void {
		$this->task();
		$start = $this->at('2026-09-01 09:00');
		$planned = $this->service->arm(config: $this->config(['legalEffect' => 'none', 'sla' => ['value' => 20, 'unit' => 'calendarDays'], 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$service = $this->service->arm(config: $this->config(['legalEffect' => 'servicenorm', 'sla' => ['value' => 40, 'unit' => 'calendarDays']]), act: FlowTimerAct::of(actor: null, now: $start));
		$legal = $this->service->arm(config: $this->config(['purpose' => 'expiry', 'legalEffect' => 'wettelijk', 'onExpiry' => 'skip', 'sla' => ['value' => 56, 'unit' => 'calendarDays'], 'ladder' => null]), act: FlowTimerAct::of(actor: null, now: $start));
		$this->taskService->method('applyTimerOutcome')->willReturn($this->store->tasks['task-1']);

		self::assertSame($planned->getFireAt()->getTimestamp(), $this->store->tasks['task-1']->getDueAt()->getTimestamp(), 'the earliest due timer projects');
		self::assertSame($legal->getFireAt()->getTimestamp(), $this->store->tasks['task-1']->getExpiresAt()->getTimestamp());

		// Each reached in turn: the planned date is overdue and silent, the service norm escalates, the legal term enforces.
		$mapper = $this->store->timerMapper();
		self::assertTrue($this->service->describe(timer: $planned, now: $start->modify('+21 days'))['overdue']);
		self::assertSame([$service], $mapper->findDueRungs(now: $start->modify('+27 days'), limit: 10), 'only the ladder-bearing timer has a rung due');
		self::assertSame(1, $this->service->fireRungs(timer: $service, now: $start->modify('+27 days')));
		self::assertSame([$legal], $mapper->findDueExpiries(now: $start->modify('+57 days'), limit: 10));
		self::assertTrue($this->service->fireExpiry(timer: $legal, now: $start->modify('+57 days')));

		self::assertSame(FlowTimer::STATE_ARMED, $this->store->timers[(string)$planned->getUuid()]->getState());
		self::assertSame(FlowTimer::STATE_ARMED, $this->store->timers[(string)$service->getUuid()]->getState());
		self::assertSame(FlowTimer::STATE_FIRED, $this->store->timers[(string)$legal->getUuid()]->getState());
		foreach ([$planned, $service] as $timer) {
			$this->assertInvariants($timer);
		}
	}//end testASubjectMayCarryThreeDeadlinesWithDifferentMomentsIndependently()

	public function testTheReleaseFormOfArmArmsTheSameTimer(): void {
		$sla  = ['sla' => ['value' => 33, 'unit' => 'calendarDays']];
		$main = $this->service->arm(config: $this->config($sla), act: FlowTimerAct::of(actor: 'alice', now: $this->at('2026-09-01 09:00')));
		$named = $this->service->arm(config: $this->config($sla), actor: 'alice', now: $this->at('2026-09-01 09:00'));
		$positional = $this->service->arm($this->config($sla), 'alice', $this->at('2026-09-01 09:00'));

		foreach ([$named, $positional] as $timer) {
			self::assertSame($main->getFireAt()->format(DATE_ATOM), $timer->getFireAt()->format(DATE_ATOM));
			self::assertSame($main->getAnchorAt()->format(DATE_ATOM), $timer->getAnchorAt()->format(DATE_ATOM));
			self::assertSame($main->getState(), $timer->getState());
		}

		self::assertSame(['alice', 'alice', 'alice'], array_map(static fn ($event): ?string => $event->getActor(), $this->store->events));
	}//end testTheReleaseFormOfArmArmsTheSameTimer()
}//end class
