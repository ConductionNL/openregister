<?php

/**
 * The business-timer lifecycle: arm, suspend, resume, extend, supersede,
 * cancel, fire — and the ONE recomputation of `fire_at` and `next_rung_at`.
 *
 * The store holds a budget and a suspension ledger, not a target instant
 * (design D-2): `suspend()` moves the running segment into `consumed_value`
 * and NULLs `running_since` and `fire_at`; `resume()` re-projects from the
 * resume instant across the calendar. Remaining time is answerable at any
 * moment, suspended included, as `budget - consumed - (running_since ?
 * measure(running_since, now) : 0)`. Every mutating operation ends in the
 * private {@see recompute()}, and nothing else writes the two derived columns.
 *
 * The task's `due_at`/`expires_at` are a PROJECTION maintained here inside the
 * same operation (design D-10): earliest open `due` timer, earliest open
 * `expiry` timer. Overdue is never written anywhere: {@see describe()} derives
 * it from the clock, and a suspended timer has no `fire_at` to be overdue by.
 *
 * The fence (design D-1): no branch in this class encodes what a specific
 * app's deadline MEANS. Every branch is time arithmetic, calendar resolution,
 * timer state or concurrency.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCA\OpenRegister\Kernel\Contracts\FlowTimerControlInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerEvent;
use OCA\OpenRegister\Db\FlowTimerEventMapperInterface;
use OCA\OpenRegister\Db\FlowTimerFire;
use OCA\OpenRegister\Db\FlowTimerFireMapperInterface;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Exception\FlowTimerStateException;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Exception\TaskConflictException;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use OCA\OpenRegister\Service\Task\TimerOutcome;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Arm, suspend, resume, extend, supersede, cancel, fire.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) One method per lifecycle
 * operation plus the derived reads; every operation is a distinct decision
 * with its own refusal rules, and splitting them across classes would
 * scatter the one recompute() they all end in.
 * @SuppressWarnings(PHPMD.TooManyMethods) The private helpers exist so every
 * operation shares ONE recompute, ONE projection and ONE event writer.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The service owns the three
 * timer mappers, the calendar, the calculator, the ladder, the task
 * projection and the task service: that is the lifecycle, not a design choice.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) Scales with the operation
 * count; the docblocks record the refusal rules the spec requires.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The sum of the operations'
 * refusal branches; each method is small.
 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4() is the codebase's uuid
 * factory, as in TaskBuilder, and DateTime::createFromInterface is PHP's own.
 */
class FlowTimerService implements FlowTimerControlInterface {

	/**
	 * The actor recorded for sweep-originated writes.
	 *
	 * @var string
	 */
	public const ACTOR_SWEEP = 'flow-timer-sweep';

	/**
	 * The states of a timer that can still be cancelled by its subject.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_STATES = [FlowTimer::STATE_ARMED, FlowTimer::STATE_SUSPENDED];

	/**
	 * Constructor.
	 *
	 * @param FlowTimerStorage    $storage    The timer tables and the connection.
	 * @param FlowTimerSubjects   $subjects   The task table, the task actions and the dispatcher.
	 * @param FlowTimerArithmetic $arithmetic The calendar, the calculator and the ladder.
	 * @param LoggerInterface     $logger     Diagnostics.
	 */
	public function __construct(
		private readonly FlowTimerStorage $storage,
		private readonly FlowTimerSubjects $subjects,
		private readonly FlowTimerArithmetic $arithmetic,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Arm a timer.
	 *
	 * Config keys: `subjectType`, `subjectUuid`, `organisation`, `runUuid`,
	 * `nodeId`, `appId`, `title`, `metadata`, `purpose` (due|expiry),
	 * `legalEffect` (none|servicenorm|wettelijk), `onExpiry`, `sla` {value,
	 * unit}, `calendar`, `ladder`, `escalationRules`, `extensionMax`, and the
	 * anchor: `anchorEvent`, `anchorEventAt` (the instant the named event
	 * happened; defaults to now), `anchorOffset`, `anchorOffsetUnit`.
	 *
	 * Refused, naming the constraint: an unknown calendar (never downgraded),
	 * an `onExpiry` on any timer whose `legalEffect` is not `wettelijk` or
	 * whose purpose is not `expiry`, an SLA outside the vocabulary, and an
	 * escalation rule whose preBreach offset resolves before the anchor.
	 *
	 * Takes main's FlowTimerAct, or the release's actor and clock, by name or by position (an actor
	 * or null in the second slot).
	 *
	 * @param array<string, mixed>     $config The timer configuration.
	 * @param FlowTimerAct|string|null $act    The arming identity and the clock ({@see FlowTimerAct::of()} reads the real clock); a string or null
	 *                                         here is the release's positional `$actor`.
	 * @param DateTimeInterface|null   $now    The clock; null reads the real one.
	 * @param string|null              $actor  The arming identity.
	 *
	 * @return FlowTimer The armed timer.
	 *
	 * @throws FlowTimerValidationException On any refused value.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	public function arm(
		array $config,
		FlowTimerAct|string|null $act = null,
		DateTimeInterface|null $now = null,
		string|null $actor = null,
	): FlowTimer {
		if (($act instanceof FlowTimerAct) === false) {
			$act = new FlowTimerAct(actor: ($actor ?? $act), now: $this->instant(now: $now));
		}

		$timer = $this->factory()->build(config: $config, act: $act);
		$this->validateArmed(scope: $this->scope(timer: $timer));

		return $this->transactional(mutation: fn (): FlowTimer => $this->insertArmed(timer: $timer, act: $act));
	}//end arm()

	/**
	 * Arm-time validation is AUTHORITATIVE: derive the deadline, resolve the ladder and
	 * check every preBreach rung on the timeline before anything is written.
	 *
	 * @param FlowTimerScope $scope The unsaved timer and its calendar.
	 *
	 * @return void
	 */
	private function validateArmed(FlowTimerScope $scope): void {
		$this->deadlines()->recompute(scope: $scope, firedKeys: []);
		$rungs = $this->arithmetic->ladder->resolveLadder(timer: $scope->timer)['rungs'];
		$this->arithmetic->ladder->validateAgainstTimeline(
			timeline: new RungTimeline(rungs: $rungs, fireAt: $scope->timer->getFireAt(), firedKeys: [], calendar: $scope->calendar),
			anchorAt: $scope->timer->getAnchorAt()
		);
	}//end validateArmed()

	/**
	 * Insert a validated timer, record that it was armed and project it.
	 *
	 * @param FlowTimer    $timer The validated, unsaved timer.
	 * @param FlowTimerAct $act   The arming identity and the clock.
	 *
	 * @return FlowTimer The persisted timer.
	 */
	private function insertArmed(FlowTimer $timer, FlowTimerAct $act): FlowTimer {
		$persisted = $this->storage->timers->insert($timer);
		$entry = new FlowTimerLedgerEntry(
			type: FlowTimerEvent::TYPE_ARMED,
			actor: $act->actor,
			reason: sprintf('Armed from anchor %s.', $persisted->getAnchorAt()->format('c')),
			moment: $act->now
		);
		$entry = $entry->withFireMoments(prior: null, next: $persisted->getFireAt());
		$this->record(timer: $persisted, entry: $entry->withBasis(basis: (string)($persisted->getMetadata()['basis'] ?? '')));
		$this->projection()->project(timer: $persisted);

		return $persisted;
	}//end insertArmed()

	/**
	 * Suspend a running timer (opschorting).
	 *
	 * `consumed_value += measure(running_since, now, budget_unit)`;
	 * `running_since`, `fire_at` and `next_rung_at` go NULL; `suspended_since`
	 * is set. Business days spent suspended over a weekend add nothing to
	 * consumption by construction. Evidenced with actor, moment, reason and basis.
	 *
	 * @param TimerSuspension $suspension The timer, the reason, the expected end and the legal ground.
	 * @param FlowTimerAct    $act        The acting identity and the clock.
	 *
	 * @return FlowTimer The suspended timer.
	 *
	 * @throws FlowTimerStateException When the timer is not armed.
	 * @throws FlowTimerValidationException When the reason is empty.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
	 */
	public function suspend(TimerSuspension $suspension, FlowTimerAct $act): FlowTimer {
		$scope = $this->scope(timer: $this->suspendableTimer(suspension: $suspension));
		$entry = $this->suspensionEntry(suspension: $suspension, act: $act)->withFireMoments(prior: $scope->timer->getFireAt(), next: null);
		$this->addConsumed(scope: $scope, now: $act->now);
		$scope->timer->setSuspendedSince($this->mutable(value: $act->now));
		$this->markSuspended(timer: $scope->timer, reason: $suspension->reason);

		return $this->transactional(
			mutation: function () use ($scope, $entry, $suspension): FlowTimer {
				$persisted = $this->persistRecomputed(scope: $scope);
				$this->record(timer: $persisted, entry: $entry);
				$this->projection()->project(timer: $persisted, suspendedUntil: $suspension->until);

				return $persisted;
			}
		);
	}//end suspend()

	/**
	 * Add the time a running timer consumed since it last started to its consumed value.
	 *
	 * @param FlowTimerScope    $scope The running timer, mutated in place, and its calendar.
	 * @param DateTimeImmutable $now   The clock.
	 *
	 * @return void
	 */
	private function addConsumed(FlowTimerScope $scope, DateTimeImmutable $now): void {
		$consumed = $this->arithmetic->calculator->measure(
			span: new CalendarSpan(from: $scope->timer->getRunningSince(), to: $now, calendar: $scope->calendar),
			unit: (string)$scope->timer->getBudgetUnit()
		);
		$scope->timer->setConsumedValue((float)$scope->timer->getConsumedValue() + max(0.0, $consumed));
	}//end addConsumed()

	/**
	 * Stop a timer's running segment and mark it suspended for a reason.
	 *
	 * @param FlowTimer $timer  The timer, mutated in place.
	 * @param string    $reason Why it is suspended.
	 *
	 * @return void
	 */
	private function markSuspended(FlowTimer $timer, string $reason): void {
		$timer->setRunningSince(null);
		$timer->setSuspendReason($reason);
		$timer->setState(FlowTimer::STATE_SUSPENDED);
	}//end markSuspended()

	/**
	 * The armed timer a suspension names.
	 *
	 * @param TimerSuspension $suspension The timer and the reason.
	 *
	 * @return FlowTimer The armed timer.
	 *
	 * @throws FlowTimerValidationException When the reason is empty.
	 * @throws FlowTimerStateException When the timer is not armed.
	 */
	private function suspendableTimer(TimerSuspension $suspension): FlowTimer {
		if (trim($suspension->reason) === '') {
			throw new FlowTimerValidationException(
				message: 'Suspending a term requires a non-empty reason: the suspension is itself a decision that has to be evidenced.'
			);
		}

		$timer = $this->storage->timers->findByUuid(uuid: $suspension->uuid);
		if ($timer->getState() !== FlowTimer::STATE_ARMED) {
			throw new FlowTimerStateException(
				message: sprintf("Timer '%s' cannot be suspended: its state is '%s', not 'armed'.", $suspension->uuid, (string)$timer->getState())
			);
		}

		return $timer;
	}//end suspendableTimer()

	/**
	 * The ledger entry a suspension records: its reason, the expected end when known, and its legal ground.
	 *
	 * @param TimerSuspension $suspension The reason, the expected end and the legal ground.
	 * @param FlowTimerAct    $act        The acting identity and the clock.
	 *
	 * @return FlowTimerLedgerEntry The suspended entry, without fire moments.
	 */
	private function suspensionEntry(TimerSuspension $suspension, FlowTimerAct $act): FlowTimerLedgerEntry {
		$untilNote = '';
		if ($suspension->until !== null) {
			$untilNote = sprintf(' Expected until %s.', $suspension->until->format('c'));
		}

		$entry = new FlowTimerLedgerEntry(
			type: FlowTimerEvent::TYPE_SUSPENDED,
			actor: $act->actor,
			reason: $suspension->reason . $untilNote,
			moment: $act->now
		);

		return $entry->withBasis(basis: (string)$suspension->basis);
	}//end suspensionEntry()

	/**
	 * Resume a suspended timer: `running_since = now` and the fire moment is
	 * re-projected from now across the calendar by the UNCONSUMED remainder.
	 *
	 * @param TimerDecision $decision The timer and why the term resumes.
	 * @param FlowTimerAct  $act      The acting identity and the clock.
	 *
	 * @return FlowTimer The running timer.
	 *
	 * @throws FlowTimerStateException When the timer is not suspended.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
	 */
	public function resume(TimerDecision $decision, FlowTimerAct $act): FlowTimer {
		$scope = $this->scope(timer: $this->resumableTimer(uuid: $decision->uuid));
		$entry = new FlowTimerLedgerEntry(type: FlowTimerEvent::TYPE_RESUMED, actor: $act->actor, reason: (string)$decision->reason, moment: $act->now);

		return $this->transactional(
			mutation: function () use ($scope, $entry, $act): FlowTimer {
				$this->markResumed(timer: $scope->timer, now: $act->now);
				$persisted = $this->persistRecomputed(scope: $scope);

				return $this->recordAndProject(timer: $persisted, entry: $entry->withFireMoments(prior: null, next: $persisted->getFireAt()));
			}
		);
	}//end resume()

	/**
	 * The timer a resume acts on, which must be suspended.
	 *
	 * @param string $uuid The timer's UUID.
	 *
	 * @return FlowTimer
	 *
	 * @throws FlowTimerStateException When the timer is not suspended.
	 */
	private function resumableTimer(string $uuid): FlowTimer {
		$timer = $this->storage->timers->findByUuid(uuid: $uuid);
		if ($timer->getState() !== FlowTimer::STATE_SUSPENDED) {
			throw new FlowTimerStateException(
				message: sprintf("Timer '%s' cannot be resumed: its state is '%s', not 'suspended'.", $uuid, (string)$timer->getState())
			);
		}

		return $timer;
	}//end resumableTimer()

	/**
	 * Bank the suspended span and arm the timer again, running from now.
	 *
	 * @param FlowTimer         $timer The suspended timer.
	 * @param DateTimeInterface $now   The resume moment.
	 *
	 * @return void
	 */
	private function markResumed(FlowTimer $timer, DateTimeInterface $now): void {
		$suspendedSince = $timer->getSuspendedSince();
		if ($suspendedSince !== null) {
			$timer->setSuspendedTotalSeconds(
				(int)$timer->getSuspendedTotalSeconds() + max(0, ($now->getTimestamp() - $suspendedSince->getTimestamp()))
			);
		}

		$timer->setRunningSince($this->mutable(value: $now));
		$timer->setSuspendedSince(null);
		$timer->setSuspendReason(null);
		$timer->setState(FlowTimer::STATE_ARMED);
	}//end markResumed()

	/**
	 * Extend a timer (verdaging) through the STANDARD path, bounded by `extension_max`.
	 *
	 * @param TimerExtensionRequest $request The timer, the amount, its unit and the rationale.
	 * @param FlowTimerAct          $act     The acting identity and the clock.
	 *
	 * @return FlowTimer The extended timer.
	 *
	 * @throws FlowTimerStateException When fired/expired, or when the bound is reached (naming it).
	 * @throws FlowTimerValidationException When the rationale is empty or the amount is not positive.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-extension-is-bounded-and-may-only-be-granted-before-expiry
	 */
	public function extend(TimerExtensionRequest $request, FlowTimerAct $act): FlowTimer {
		$timer = $this->storage->timers->findByUuid(uuid: $request->uuid);
		$this->assertExtendable(timer: $timer, now: $act->now);

		if ((int)$timer->getExtensionCount() >= (int)$timer->getExtensionMax()) {
			throw new FlowTimerStateException(
				message: sprintf(
					"Timer '%s' has reached its extension bound of %d; a further extension requires the separately authorized override.",
					$request->uuid,
					(int)$timer->getExtensionMax()
				)
			);
		}

		$grant = new TimerExtensionGrant(extension: $request->extension(basis: 'Awb 4:14'), act: $act);
		return $this->applyExtension(timer: $timer, grant: $grant);
	}//end extend()

	/**
	 * Extend BEYOND the bound: a distinct, separately authorized operation,
	 * recorded as an override. Not a flag on {@see extend()}, because the flag
	 * becomes the default caller within a release.
	 *
	 * @param TimerExtensionRequest $request The timer, the amount, its unit and the rationale.
	 * @param FlowTimerAct          $act     The authorizing identity (required) and the clock.
	 *
	 * @return FlowTimer The extended timer.
	 *
	 * @throws FlowTimerStateException When fired/expired.
	 * @throws FlowTimerValidationException When the rationale or actor is empty.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-extension-is-bounded-and-may-only-be-granted-before-expiry
	 */
	public function extendWithOverride(TimerExtensionRequest $request, FlowTimerAct $act): FlowTimer {
		if (trim((string)$act->actor) === '') {
			throw new FlowTimerValidationException(message: 'An extension override requires an authorizing identity.');
		}

		$timer = $this->storage->timers->findByUuid(uuid: $request->uuid);
		$this->assertExtendable(timer: $timer, now: $act->now);

		$grant = new TimerExtensionGrant(extension: $request->extension(basis: 'override'), act: $act);
		return $this->applyExtension(timer: $timer, grant: $grant);
	}//end extendWithOverride()

	/**
	 * The anchoring event moved: mark this timer superseded and arm a
	 * successor from the new anchor, carrying `consumed_value` forward and
	 * inheriting a fire row for every rung still in the past under the NEW
	 * deadline (design D-4). The superseded row never fires.
	 *
	 * @param TimerAnchorMove $move   The timer to supersede and the new instant of its anchoring event.
	 * @param TimerChange     $change Why the anchor moved, the acting identity, and the clock.
	 *
	 * @return FlowTimer The successor.
	 *
	 * @throws FlowTimerStateException When the timer is not open.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function supersede(TimerAnchorMove $move, TimerChange $change): FlowTimer {
		return $this->reanchor(
			decision: new TimerDecision(uuid: $move->uuid, reason: $change->reason),
			act: new FlowTimerAct(actor: $change->actor, now: $this->instant(now: $change->now), when: $move->anchorEventAt)
		);
	}//end supersede()

	/**
	 * Supersede a timer whose anchoring event moved, as {@see supersede()} documents.
	 *
	 * @param TimerDecision $decision The timer to supersede and why the anchor moved.
	 * @param FlowTimerAct             $act      The acting identity, the clock, and as `when` the new instant of the anchoring event.
	 * @param TimerCalendarSwitch|null $switch   The calendar the successor moves to, keeping the anchor; null to keep the calendar.
	 *
	 * @return FlowTimer The successor.
	 *
	 * @throws FlowTimerStateException When the timer is not open.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
	 */
	private function reanchor(TimerDecision $decision, FlowTimerAct $act, ?TimerCalendarSwitch $switch=null): FlowTimer {
		$prior = $this->supersedableTimer(decision: $decision);
		$priorScope = $this->scope(timer: $prior);
		$successor = $this->factory()->successor(scope: $priorScope, act: $act);
		$next = new FlowTimerScope(timer: $successor, calendar: $this->successorCalendar(successor: $successor, prior: $priorScope, switch: $switch));
		$priorFired = $this->storage->fires->findByTimer(timerUuid: $decision->uuid);
		$succession = new TimerSuccession(prior: $prior, priorFireAt: $prior->getFireAt(), priorFired: $priorFired, act: $act);
		$entry = $this->supersededEntry(decision: $decision, act: $act)->withFireMoments(prior: $succession->priorFireAt, next: $successor->getFireAt());

		return $this->transactional(
			mutation: function () use ($priorScope, $entry, $next, $succession): FlowTimer {
				$this->closeSuperseded(scope: $priorScope, entry: $entry);

				return $this->armSuccessor(scope: $next, succession: $succession);
			}
		);
	}//end reanchor()

	/**
	 * The calendar a successor is measured on: its predecessor's, or the one a switch names.
	 *
	 * @param FlowTimer                $successor The unsaved successor, mutated in place on a switch.
	 * @param FlowTimerScope           $prior     The superseded timer and its calendar.
	 * @param TimerCalendarSwitch|null $switch    The calendar the successor moves to, if any.
	 *
	 * @return WorkingCalendar The successor's calendar.
	 */
	private function successorCalendar(FlowTimer $successor, FlowTimerScope $prior, ?TimerCalendarSwitch $switch): WorkingCalendar {
		if ($switch === null) {
			return $prior->calendar;
		}

		// The anchor did NOT move, the calendar under it did: the successor
		// keeps the anchor and the running segment, and is measured on the
		// calendar its new record type names (identity-survives-a-move 1.2).
		$successor->setAnchorAt($prior->timer->getAnchorAt());
		$successor->setRunningSince($prior->timer->getRunningSince());

		return $this->switchCalendar(timer: $successor, switch: $switch);
	}//end successorCalendar()

	/**
	 * Insert a successor, inherit a fire row for every rung still in the past under its
	 * deadline, derive that deadline, and record and project the re-armed timer.
	 *
	 * @param FlowTimerScope   $scope      The unsaved successor and its calendar.
	 * @param TimerSuccession  $succession The superseded timer, its prior fire moment and rows, and the act.
	 *
	 * @return FlowTimer The persisted successor.
	 */
	private function armSuccessor(FlowTimerScope $scope, TimerSuccession $succession): FlowTimer {
		// The successor must exist before its inherited fire rows.
		$persisted = $this->storage->timers->insert($scope->timer);
		$scope = new FlowTimerScope(timer: $persisted, calendar: $scope->calendar);
		$inherited = [];
		if ($succession->priorFired !== []) {
			$passed = $this->passedRungKeys(scope: $scope, now: $succession->act->now);
			$inherited = $this->inheritFires(successor: $persisted, fires: $this->firesFor(fires: $succession->priorFired, keys: $passed));
		}

		$this->deadlines()->recompute(scope: $scope, firedKeys: $inherited);
		$persisted = $this->storage->timers->update($persisted);
		$entry = $this->reArmedEntry(prior: $succession->prior, act: $succession->act);
		$this->record(timer: $persisted, entry: $entry->withFireMoments(prior: $succession->priorFireAt, next: $persisted->getFireAt()));
		$this->projection()->project(timer: $persisted);

		return $persisted;
	}//end armSuccessor()

	/**
	 * The open timer a supersession names.
	 *
	 * @param TimerDecision $decision The timer to supersede.
	 *
	 * @return FlowTimer The open timer.
	 *
	 * @throws FlowTimerStateException When the timer is not open.
	 */
	private function supersedableTimer(TimerDecision $decision): FlowTimer {
		$prior = $this->storage->timers->findByUuid(uuid: $decision->uuid);
		if ($prior->isOpen() === false) {
			throw new FlowTimerStateException(
				message: sprintf("Timer '%s' cannot be superseded: its state is '%s'.", $decision->uuid, (string)$prior->getState())
			);
		}

		return $prior;
	}//end supersedableTimer()

	/**
	 * Point a successor at the calendar a switch names and resolve that calendar.
	 *
	 * @param FlowTimer           $timer  The successor, mutated in place.
	 * @param TimerCalendarSwitch $switch The calendar the successor moves to.
	 *
	 * @return WorkingCalendar The successor's calendar.
	 */
	private function switchCalendar(FlowTimer $timer, TimerCalendarSwitch $switch): WorkingCalendar {
		$switch->applyTo(timer: $timer);

		return WorkingCalendarScope::ofTimer(timer: $timer)->calendarFrom(calendars: $this->arithmetic->calendars);
	}//end switchCalendar()

	/**
	 * Mark a timer superseded, derive its deadline without rungs, persist it and record why.
	 *
	 * @param FlowTimerScope       $scope The superseded timer and its calendar.
	 * @param FlowTimerLedgerEntry $entry The superseded entry, with its fire moments.
	 *
	 * @return void
	 */
	private function closeSuperseded(FlowTimerScope $scope, FlowTimerLedgerEntry $entry): void {
		$scope->timer->setState(FlowTimer::STATE_SUPERSEDED);
		$this->deadlines()->recompute(scope: $scope, firedKeys: []);
		$this->storage->timers->update($scope->timer);
		$this->record(timer: $scope->timer, entry: $entry);
	}//end closeSuperseded()

	/**
	 * The ledger entry that closes a superseded timer.
	 *
	 * @param TimerDecision $decision Why the anchor moved.
	 * @param FlowTimerAct  $act      The acting identity and the clock.
	 *
	 * @return FlowTimerLedgerEntry The superseded entry, without fire moments.
	 */
	private function supersededEntry(TimerDecision $decision, FlowTimerAct $act): FlowTimerLedgerEntry {
		return new FlowTimerLedgerEntry(type: FlowTimerEvent::TYPE_SUPERSEDED, actor: $act->actor, reason: (string)$decision->reason, moment: $act->now);
	}//end supersededEntry()

	/**
	 * The ledger entry that arms a successor from a moved anchor.
	 *
	 * @param FlowTimer    $prior The superseded timer.
	 * @param FlowTimerAct $act   The acting identity and the clock.
	 *
	 * @return FlowTimerLedgerEntry The armed entry, without fire moments.
	 */
	private function reArmedEntry(FlowTimer $prior, FlowTimerAct $act): FlowTimerLedgerEntry {
		return new FlowTimerLedgerEntry(
			type: FlowTimerEvent::TYPE_ARMED,
			actor: $act->actor,
			reason: sprintf("Re-armed from moved anchor; supersedes '%s'.", (string)$prior->getUuid()),
			moment: $act->now
		);
	}//end reArmedEntry()

	/**
	 * Cancel every OPEN timer of a subject, with a reason. Idempotent; never
	 * deletes; a recorded breach stays recorded. Runs in the CALLER's
	 * transaction so a terminality listener lands it in the same operation.
	 *
	 * @param TimerSubjectRef $subject The subject type and uuid.
	 * @param TimerChange     $change  Why, the propagation source recorded as actor, and the clock.
	 *
	 * @return int How many timers were cancelled.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function cancelForSubject(TimerSubjectRef $subject, TimerChange $change): int {
		$open = $this->storage->timers->findBySubject(subject: new TimerSubject(type: $subject->type, uuid: $subject->uuid), states: self::OPEN_STATES);
		$cancellation = $this->cancellation(change: $change);
		return $this->cancelAll(timers: $open, cancellation: $cancellation);
	}//end cancelForSubject()

	/**
	 * The subject moved to another record type: move every OPEN timer whose
	 * calendar its record type named onto the calendar the new one names.
	 *
	 * An armed timer is superseded with the change's reason (`moved`) and a
	 * successor keeps its anchor, running segment and consumed time, measured
	 * on the new calendar, so its deadline is re-projected and the ledger
	 * shows why. A suspended timer has no fire moment until it resumes, and
	 * resume measures the remainder against the timer's own calendar, so it
	 * is pointed at the new calendar in place. A timer whose calendar came
	 * from its own configuration, its unit or the instance is not touched,
	 * and neither is one whose calendar does not change.
	 *
	 * @param TimerSubjectRef $subject    The subject type and uuid.
	 * @param string          $recordType The schema the subject now has.
	 * @param TimerChange     $change     Why (`moved`), the acting identity, and the clock.
	 *
	 * @return int How many timers changed calendar.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-move-between-registers-and-schemas-without-changing-identity
	 */
	#[\Override]
	public function recalendarForSubject(TimerSubjectRef $subject, string $recordType, TimerChange $change): int {
		$slug  = $this->arithmetic->calendars->recordTypeCalendar(schema: $recordType);
		$open  = $this->storage->timers->findBySubject(subject: new TimerSubject(type: $subject->type, uuid: $subject->uuid), states: self::OPEN_STATES);
		$count = 0;
		foreach ($open as $timer) {
			$switch = TimerCalendarSwitch::forTimer(timer: $timer, calendarSlug: $slug, recordType: $recordType);
			if ($switch !== null) {
				$this->recalendar(timer: $timer, switch: $switch, change: $change);
				$count++;
			}
		}

		return $count;
	}//end recalendarForSubject()

	/**
	 * Move one open timer onto the calendar a switch names: a suspended timer only
	 * changes calendar, a running one is re-anchored onto a successor.
	 *
	 * @param FlowTimer           $timer  The open timer.
	 * @param TimerCalendarSwitch $switch The calendar it moves to.
	 * @param TimerChange         $change Why, the actor and the clock.
	 *
	 * @return void
	 */
	private function recalendar(FlowTimer $timer, TimerCalendarSwitch $switch, TimerChange $change): void {
		if ($timer->getState() === FlowTimer::STATE_SUSPENDED) {
			$switch->applyTo(timer: $timer);
			$this->storage->timers->update($timer);
			return;
		}

		$this->reanchor(
			decision: new TimerDecision(uuid: (string)$timer->getUuid(), reason: $change->reason),
			act: new FlowTimerAct(actor: $change->actor, now: $this->instant(now: $change->now), when: ($timer->getAnchorAt() ?? $timer->getRunningSince())),
			switch: $switch
		);
	}//end recalendar()

	/**
	 * Cancel every OPEN timer a run terminality reaches: the run as subject,
	 * or the run as provenance.
	 *
	 * @param string      $runUuid The run uuid.
	 * @param TimerChange $change  Why, the propagation source recorded as actor, and the clock.
	 *
	 * @return int How many timers were cancelled.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-business-timer-is-durable-subject-bound-and-cancelled-by-completion
	 */
	#[\Override]
	public function cancelForRun(string $runUuid, TimerChange $change): int {
		return $this->cancelRunTimers(runUuid: $runUuid, cancellation: $this->cancellation(change: $change));
	}//end cancelForRun()

	/**
	 * The ledger entry a cancellation records on each timer it closes.
	 *
	 * @param TimerChange $change Why, the actor, and the clock.
	 *
	 * @return FlowTimerLedgerEntry The cancellation entry.
	 */
	private function cancellation(TimerChange $change): FlowTimerLedgerEntry {
		return new FlowTimerLedgerEntry(
			type: FlowTimerEvent::TYPE_CANCELLED,
			actor: $change->actor,
			reason: $change->reason,
			moment: $this->instant(now: $change->now)
		);
	}//end cancellation()

	/**
	 * Cancel one open timer with a recorded reason; a timer that is no longer open is left as it is.
	 *
	 * @param TimerDecision $decision The timer and why it is cancelled.
	 * @param TimerChange   $change   The acting identity and the clock; its reason is used when the decision has none.
	 *
	 * @return bool True when the timer was open and is now cancelled.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function cancelTimer(TimerDecision $decision, TimerChange $change): bool {
		$timer = $this->storage->timers->findByUuid($decision->uuid);
		if ($timer->isOpen() === false) {
			return false;
		}

		$reason = ($decision->reason ?? $change->reason);
		$cancellation = $this->cancellation(change: new TimerChange(reason: $reason, actor: $change->actor, now: $change->now));
		$this->cancelAll(timers: [$timer], cancellation: $cancellation);

		return true;
	}//end cancelTimer()

	/**
	 * Cancel every open timer a run reaches; nothing for an empty run uuid.
	 *
	 * @param string               $runUuid      The run uuid.
	 * @param FlowTimerLedgerEntry $cancellation The cancelled entry: actor, reason and moment.
	 *
	 * @return int How many timers were cancelled.
	 */
	private function cancelRunTimers(string $runUuid, FlowTimerLedgerEntry $cancellation): int {
		if (trim($runUuid) === '') {
			return 0;
		}

		return $this->cancelAll(timers: $this->storage->timers->findOpenByRun(runUuid: $runUuid), cancellation: $cancellation);
	}//end cancelRunTimers()

	/**
	 * The derived read API: overdue, remaining and overdue-by, computed from
	 * the clock and the stored budget. Correct with the sweep disabled; a
	 * suspended timer is never overdue and still answers its remainder.
	 *
	 * @param FlowTimer $timer The timer.
	 * @param DateTimeInterface|null $now The clock.
	 *
	 * @return array{
	 *     overdue: bool, remaining: float, unit: string, overdueBy: float|null, fireAt: string|null, state: string,
	 *     unrolledAt: string|null, rolledBy: mixed, timeZone: string, fireAtLocal: string|null, unrolledAtLocal: string|null
	 * } The derivation.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-overdue-is-derived-from-the-clock-and-never-stored
	 */
	public function describe(FlowTimer $timer, ?DateTimeInterface $now = null): array {
		$now = $this->instant(now: $now);
		$scope = $this->scope(timer: $timer);
		$overdueBy = $this->overdueBy(scope: $scope, now: $now);

		return [
			'overdue' => ($overdueBy !== null),
			'remaining' => $this->deadlines()->remaining(scope: $scope, now: $now),
			'unit' => (string)$timer->getBudgetUnit(),
			'overdueBy' => $overdueBy,
			'fireAt' => $timer->getFireAt()?->format('c'),
			'state' => (string)$timer->getState(),
			// Both NULL unless a roll actually moved the deadline. A handler
			// looking at a term that ends on Tuesday has to be able to read
			// that Monday was Tweede Paasdag; a date that moved with no
			// explanation is one somebody will challenge and nobody can
			// defend.
			'unrolledAt' => $timer->getUnrolledAt()?->format('c'),
			'rolledBy' => $timer->getRolledBy(),
		] + $this->localMoments(scope: $scope);
	}//end describe()

	/**
	 * The instants stay UTC; beside them the date as the organisation reads it, in
	 * the calendar's zone and naming it (calendar-time-zone 2.3), so a handler is not
	 * left converting a statutory deadline.
	 *
	 * @param FlowTimerScope $scope The timer and its calendar.
	 *
	 * @return array{timeZone: string, fireAtLocal: string|null, unrolledAtLocal: string|null}
	 */
	private function localMoments(FlowTimerScope $scope): array {
		$zone = $scope->calendar->getTimezone();

		return [
			'timeZone' => $zone,
			'fireAtLocal' => $this->localDate(moment: $scope->timer->getFireAt(), zone: $zone),
			'unrolledAtLocal' => $this->localDate(moment: $scope->timer->getUnrolledAt(), zone: $zone),
		];
	}//end localMoments()

	/**
	 * An instant as a local date in a zone, naming the zone: `2027-06-30 23:59 Europe/Amsterdam`.
	 *
	 * @param DateTimeInterface|null $moment The instant, or null.
	 * @param string                 $zone   The IANA zone.
	 *
	 * @return string|null The local date, or null when there is no instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function localDate(?DateTimeInterface $moment, string $zone): ?string {
		if ($moment === null) {
			return null;
		}

		$local = (new DateTimeImmutable('@'.$moment->format('U')))->setTimezone(new DateTimeZone($zone));

		return $local->format('Y-m-d H:i').' '.$zone;
	}//end localDate()

	/**
	 * How far an armed timer is past its fire moment, or null when it is not.
	 *
	 * @param FlowTimerScope    $scope The timer and its calendar.
	 * @param DateTimeImmutable $now   The clock.
	 *
	 * @return float|null The overrun.
	 */
	private function overdueBy(FlowTimerScope $scope, DateTimeImmutable $now): ?float {
		$timer = $scope->timer;
		$fireAt = $timer->getFireAt();
		if ($timer->getState() !== FlowTimer::STATE_ARMED || $fireAt === null || $fireAt >= $now) {
			return null;
		}

		$span = new CalendarSpan(from: $fireAt, to: $now, calendar: $scope->calendar);
		return $this->arithmetic->calculator->measure(span: $span, unit: (string)$timer->getBudgetUnit());
	}//end overdueBy()

	/**
	 * The history of a timer, oldest first.
	 *
	 * @param string $uuid The timer uuid.
	 *
	 * @return array<int, FlowTimerEvent> The events.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-suspended-deadline-holds-elapsed-time-not-a-moment
	 */
	public function history(string $uuid): array {
		return $this->storage->events->findByTimer(timerUuid: $uuid);
	}//end history()

	/**
	 * Fire an EXPIRY timer whose moment has passed: claim it conditionally,
	 * record the breach, apply the enforcing outcome as a named task action,
	 * raise the transition. Zero affected rows on the claim means another
	 * pass owns it and nothing is applied. A task that completed in the
	 * meantime (a lost race, surfacing as {@see TaskConflictException}) is
	 * "nothing to do", not an error.
	 *
	 * @param FlowTimer $timer The due timer, as read by the sweep.
	 * @param DateTimeInterface $now The sweep instant.
	 *
	 * @return boolean True when THIS call fired the timer.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-advisory-due-date-notifies-an-enforcing-expiry-transitions
	 */
	public function fireExpiry(FlowTimer $timer, DateTimeInterface $now): bool {
		$uuid = (string)$timer->getUuid();
		if ($this->storage->timers->claimFired(uuid: $uuid, firedAt: $now) === false) {
			return false;
		}

		$this->markFired(timer: $timer, now: $now);
		$this->storage->timers->update($timer);

		$entry = $this->expiryEntry(timer: $timer, now: $now);
		$this->record(timer: $timer, entry: $entry->withFireMoments(prior: $timer->getFireAt(), next: null));

		$this->applyOutcome(timer: $timer);
		$this->dispatchExpiry(timer: $timer);
		$this->projection()->project(timer: $timer);

		return true;
	}//end fireExpiry()

	/**
	 * Mark a claimed timer fired and breached; no rung follows a fired timer.
	 *
	 * @param FlowTimer         $timer The timer, mutated in place.
	 * @param DateTimeInterface $now   The fire moment.
	 *
	 * @return void
	 */
	private function markFired(FlowTimer $timer, DateTimeInterface $now): void {
		$timer->setState(FlowTimer::STATE_FIRED);
		$timer->setFiredAt($this->mutable(value: $now));
		$timer->setBreached(true);
		$timer->setNextRungAt(null);
	}//end markFired()

	/**
	 * The ledger entry an expiry records: `breached` for a statutory term, `fired` otherwise.
	 *
	 * @param FlowTimer         $timer The fired timer.
	 * @param DateTimeInterface $now   The sweep instant.
	 *
	 * @return FlowTimerLedgerEntry The entry, without fire moments.
	 */
	private function expiryEntry(FlowTimer $timer, DateTimeInterface $now): FlowTimerLedgerEntry {
		$type = FlowTimerEvent::TYPE_FIRED;
		if ($timer->getLegalEffect() === FlowTimer::LEGAL_WETTELIJK) {
			$type = FlowTimerEvent::TYPE_BREACHED;
		}

		return new FlowTimerLedgerEntry(
			type: $type,
			actor: self::ACTOR_SWEEP,
			reason: sprintf("Expiry reached; outcome '%s'.", (string)$timer->getOnExpiry()),
			moment: $now
		);
	}//end expiryEntry()

	/**
	 * Raise the critical expiry transition of a fired timer.
	 *
	 * @param FlowTimer $timer The fired timer.
	 *
	 * @return void
	 */
	private function dispatchExpiry(FlowTimer $timer): void {
		$this->subjects->dispatcher->dispatchTyped(
			new FlowTimerFiredEvent(
				timer: $timer,
				firing: new TimerFiring(
					kind: FlowTimerFiredEvent::KIND_EXPIRY,
					transition: 'expiry:' . (string)($timer->getOnExpiry() ?? 'none')
				),
				notice: new EscalationNotice(priority: 'critical')
			)
		);
	}//end dispatchExpiry()

	/**
	 * Fire every due, unfired rung of a timer, in ladder order, each claimed
	 * by its ledger INSERT before the transition is raised (design D-7). A
	 * duplicate key means another pass owns the rung. Ends by recomputing
	 * `next_rung_at`.
	 *
	 * @param FlowTimer $timer The timer with a due rung, as read by the sweep.
	 * @param DateTimeInterface $now The sweep instant.
	 *
	 * @return int How many rungs THIS call fired.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-each-escalation-rung-fires-exactly-once
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-task-nearing-its-deadline-warns-its-assignee-once
	 */
	public function fireRungs(FlowTimer $timer, DateTimeInterface $now): int {
		if ($timer->getState() !== FlowTimer::STATE_ARMED || $timer->getFireAt() === null) {
			return 0;
		}

		$scope = $this->scope(timer: $timer);
		$ladder = $this->arithmetic->ladder->resolveLadder(timer: $timer);
		$timeline = $this->ledgerTimeline(scope: $scope, rungs: $ladder['rungs']);
		$audience = new EscalationAudience(subject: $this->projection()->subjectTask(timer: $timer), roleBindings: $ladder['roleBindings']);
		$due = $this->arithmetic->ladder->dueRungs(timeline: $timeline, now: $now);
		$fired = $this->fireDue(pass: new RungPass(timer: $timer, audience: $audience, now: $now), due: $due);

		$firedKeys = array_merge($timeline->firedKeys, array_map(static fn (array $entry): string => (string)$entry['rung']['key'], $due));
		$this->deadlines()->recompute(scope: $scope, firedKeys: $firedKeys);
		$this->storage->timers->update($timer);

		return $fired;
	}//end fireRungs()

	/**
	 * A timer's rungs placed against its fire moment, minus the rungs already in its ledger.
	 *
	 * @param FlowTimerScope                   $scope The armed timer and its calendar.
	 * @param array<int, array<string, mixed>> $rungs The resolved rungs.
	 *
	 * @return RungTimeline The timeline.
	 */
	private function ledgerTimeline(FlowTimerScope $scope, array $rungs): RungTimeline {
		$firedKeys = $this->firedKeys(timerUuid: (string)$scope->timer->getUuid());

		return new RungTimeline(rungs: $rungs, fireAt: $scope->timer->getFireAt(), firedKeys: $firedKeys, calendar: $scope->calendar);
	}//end ledgerTimeline()

	/**
	 * Claim and raise every due rung of one pass; a rung another pass already owns is skipped.
	 *
	 * @param RungPass                         $pass The timer, its audience and the clock.
	 * @param array<int, array<string, mixed>> $due  The due entries, each with its `rung`.
	 *
	 * @return int How many rungs THIS pass raised.
	 */
	private function fireDue(RungPass $pass, array $due): int {
		$fired = 0;
		foreach ($due as $entry) {
			$event = $this->rungEvent(rung: $entry['rung'], pass: $pass);
			$row = $this->rungFire(timer: $pass->timer, rung: $entry['rung']);
			$row->setFiredAt($this->mutable(value: $pass->now));
			if ($this->raiseClaimed(fire: $row, event: $event) === true) {
				$fired++;
			}
		}

		return $fired;
	}//end fireDue()

	/**
	 * The fired event a due rung raises, noticing the recipients its audience resolves to.
	 *
	 * @param array<string, mixed> $rung The resolved rung.
	 * @param RungPass             $pass The timer, the subject task and the ladder's role bindings.
	 *
	 * @return FlowTimerFiredEvent
	 */
	private function rungEvent(array $rung, RungPass $pass): FlowTimerFiredEvent {
		$recipients = $this->arithmetic->ladder->resolveRecipients(rung: $rung, audience: $pass->audience);
		$notice     = $this->rungNotice(rung: $rung, recipients: $recipients);

		return new FlowTimerFiredEvent(timer: $pass->timer, firing: $this->rungFiring(rung: $rung), notice: $notice);
	}//end rungEvent()

	/**
	 * Claim a rung by inserting its fire row and, only when this call owns it, raise its transition.
	 *
	 * @param FlowTimerFire       $fire  The fire row; the INSERT is the claim.
	 * @param FlowTimerFiredEvent $event The transition to raise once claimed.
	 *
	 * @return boolean True when THIS call claimed the rung; false when another pass owns it.
	 */
	private function raiseClaimed(FlowTimerFire $fire, FlowTimerFiredEvent $event): bool {
		if ($this->storage->fires->claim(fire: $fire) === null) {
			return false;
		}

		$this->subjects->dispatcher->dispatchTyped($event);

		return true;
	}//end raiseClaimed()

	/**
	 * The fire row that claims a rung of a timer; the caller sets the fire moment.
	 *
	 * @param FlowTimer            $timer The timer.
	 * @param array<string, mixed> $rung  The resolved rung.
	 *
	 * @return FlowTimerFire The unsaved, non-inherited row.
	 */
	private function rungFire(FlowTimer $timer, array $rung): FlowTimerFire {
		$row = new FlowTimerFire();
		$row->setTimerUuid((string)$timer->getUuid());
		$row->setRungKey((string)$rung['key']);
		$row->setTransitionAction('escalation:' . (string)$rung['key']);
		$row->setRecipientRoles(array_values(array_unique(array_merge($rung['notifyRole'], $rung['escalateToRole']))));
		$row->setPriority((string)$rung['priority']);
		$row->setInherited(false);

		return $row;
	}//end rungFire()

	/**
	 * The escalation transition a fired rung raises.
	 *
	 * @param array<string, mixed> $rung The resolved rung.
	 *
	 * @return TimerFiring The rung firing.
	 */
	private function rungFiring(array $rung): TimerFiring {
		return new TimerFiring(
			kind: FlowTimerFiredEvent::KIND_RUNG,
			transition: 'escalation:' . (string)$rung['key'],
			rungKey: (string)$rung['key'],
			rungTrigger: (string)$rung['trigger']
		);
	}//end rungFiring()

	/**
	 * The notice a fired rung sends.
	 *
	 * @param array<string, mixed> $rung       The resolved rung.
	 * @param array<int, mixed>    $recipients Its resolved recipients.
	 *
	 * @return EscalationNotice The notice.
	 */
	private function rungNotice(array $rung, array $recipients): EscalationNotice {
		return new EscalationNotice(
			recipients: $recipients,
			priority: (string)$rung['priority'],
			message: $rung['message'],
			consequence: ($rung['consequence'] ?? null)
		);
	}//end rungNotice()

	/**
	 * Refuse an extension on a timer that is not open or whose term has run out.
	 *
	 * @param FlowTimer $timer The timer.
	 * @param DateTimeImmutable $now The clock.
	 *
	 * @return void
	 *
	 * @throws FlowTimerStateException When fired, cancelled, superseded or past its fire moment.
	 */
	private function assertExtendable(FlowTimer $timer, DateTimeImmutable $now): void {
		if ($timer->isOpen() === false) {
			throw new FlowTimerStateException(
				message: sprintf(
					"Timer '%s' cannot be extended: its state is '%s'. A term that has run out cannot be lengthened retroactively; the recorded breach stands.",
					(string)$timer->getUuid(),
					(string)$timer->getState()
				)
			);
		}

		$this->assertNotRunOut(timer: $timer, now: $now);
	}//end assertExtendable()

	/**
	 * Refuse an extension on an open timer whose fire moment has passed.
	 *
	 * @param FlowTimer         $timer The open timer.
	 * @param DateTimeImmutable $now   The clock.
	 *
	 * @return void
	 *
	 * @throws FlowTimerStateException When its fire moment has passed.
	 */
	private function assertNotRunOut(FlowTimer $timer, DateTimeImmutable $now): void {
		if ($timer->getFireAt() === null || $timer->getFireAt() > $now) {
			return;
		}

		throw new FlowTimerStateException(
			message: sprintf(
				"Timer '%s' cannot be extended: its fire moment %s has passed. A term that has run out cannot be lengthened retroactively.",
				(string)$timer->getUuid(),
				$timer->getFireAt()->format('c')
			)
		);
	}//end assertNotRunOut()

	/**
	 * The shared body of extend() and extendWithOverride().
	 *
	 * @param FlowTimer           $timer The open timer.
	 * @param TimerExtensionGrant $grant The extension and the act that grants it.
	 *
	 * @return FlowTimer The extended timer.
	 *
	 * @throws FlowTimerValidationException When the rationale is empty or the amount is not positive.
	 */
	private function applyExtension(FlowTimer $timer, TimerExtensionGrant $grant): FlowTimer {
		$grant->extension->assertValid();
		$scope = $this->scope(timer: $timer);
		$added = $this->addedBudget(extension: $grant->extension, scope: $scope);
		$entry = $this->extensionEntry(grant: $grant, added: $added);

		return $this->transactional(
			mutation: function () use ($scope, $added, $entry): FlowTimer {
				$priorFireAt = $scope->timer->getFireAt();
				$this->addBudget(timer: $scope->timer, added: $added);
				$persisted = $this->persistRecomputed(scope: $scope);

				return $this->recordAndProject(timer: $persisted, entry: $entry->withFireMoments(prior: $priorFireAt, next: $persisted->getFireAt()));
			}
		);
	}//end applyExtension()

	/**
	 * The ledger entry an extension records, with its basis and the budget it added.
	 *
	 * @param TimerExtensionGrant $grant The extension and the act granting it.
	 * @param float               $added The budget added, in the timer's unit.
	 *
	 * @return FlowTimerLedgerEntry The extended entry, without fire moments.
	 */
	private function extensionEntry(TimerExtensionGrant $grant, float $added): FlowTimerLedgerEntry {
		$entry = new FlowTimerLedgerEntry(
			type: FlowTimerEvent::TYPE_EXTENDED,
			actor: $grant->act->actor,
			reason: $grant->extension->reason(),
			moment: $grant->act->now
		);

		return $entry->withBasis(basis: $grant->extension->basis, impact: $added);
	}//end extensionEntry()

	/**
	 * Add budget to a timer and count the extension.
	 *
	 * @param FlowTimer $timer The timer, mutated in place.
	 * @param float     $added The budget to add, in the timer's unit.
	 *
	 * @return void
	 */
	private function addBudget(FlowTimer $timer, float $added): void {
		$timer->setBudgetValue((float)$timer->getBudgetValue() + $added);
		$timer->setExtensionCount((int)$timer->getExtensionCount() + 1);
	}//end addBudget()

	/**
	 * An extension's amount converted into the timer's budget unit on its calendar.
	 *
	 * @param FlowTimerExtension $extension The amount and its unit.
	 * @param FlowTimerScope     $scope     The timer and its calendar.
	 *
	 * @return float The budget to add.
	 *
	 * @throws FlowTimerValidationException When the unit is unknown.
	 */
	private function addedBudget(FlowTimerExtension $extension, FlowTimerScope $scope): float {
		return $this->arithmetic->calculator->convert(
			conversion: new UnitConversion(
				value: (float)$extension->amount,
				fromUnit: $this->arithmetic->calculator->validateUnit(unit: $extension->unit),
				toUnit: (string)$scope->timer->getBudgetUnit(),
				calendar: $scope->calendar
			)
		);
	}//end addedBudget()

	/**
	 * The successor's rung keys whose instant is already in the past under its
	 * deadline; a rung pushed back into the future will fire again, legitimately.
	 *
	 * @param FlowTimerScope    $scope The persisted successor and its calendar.
	 * @param DateTimeImmutable $now   The clock.
	 *
	 * @return array<int, string> The rung keys.
	 */
	private function passedRungKeys(FlowTimerScope $scope, DateTimeImmutable $now): array {
		// The successor's fire moment, without the ladder (no ledger yet).
		$fireAt = $this->deadlines()->landed(scope: $scope);
		$byKey = [];
		foreach ($this->arithmetic->ladder->resolveLadder(timer: $scope->timer)['rungs'] as $rung) {
			$byKey[(string)$rung['key']] = $rung;
		}

		$timeline = new RungTimeline(rungs: array_values($byKey), fireAt: $fireAt, firedKeys: [], calendar: $scope->calendar);
		$passed = [];
		foreach ($byKey as $key => $rung) {
			if ($this->arithmetic->ladder->rungInstant(rung: $rung, timeline: $timeline) <= $now) {
				$passed[] = (string)$key;
			}
		}

		return $passed;
	}//end passedRungKeys()

	/**
	 * The fire rows whose rung key is in the given set, in their original order.
	 *
	 * @param array<int, FlowTimerFire> $fires The predecessor's fire rows.
	 * @param array<int, string>        $keys  The rung keys to keep.
	 *
	 * @return array<int, FlowTimerFire> The kept rows.
	 */
	private function firesFor(array $fires, array $keys): array {
		return array_values(
			array_filter($fires, static fn (FlowTimerFire $fire): bool => in_array((string)$fire->getRungKey(), $keys, true))
		);
	}//end firesFor()

	/**
	 * Copy forward the given fire rows onto the successor, each claimed.
	 *
	 * @param FlowTimer                 $successor The persisted successor.
	 * @param array<int, FlowTimerFire> $fires     The predecessor rows still in the past.
	 *
	 * @return array<int, string> The inherited rung keys.
	 */
	private function inheritFires(FlowTimer $successor, array $fires): array {
		$inherited = [];
		foreach ($fires as $fire) {
			if ($this->storage->fires->claim(fire: $this->inheritedFire(successor: $successor, fire: $fire)) !== null) {
				$inherited[] = (string)$fire->getRungKey();
			}
		}

		return $inherited;
	}//end inheritFires()

	/**
	 * A predecessor's fire row copied onto its successor, marked inherited.
	 *
	 * @param FlowTimer     $successor The persisted successor.
	 * @param FlowTimerFire $fire      The predecessor's row.
	 *
	 * @return FlowTimerFire The unsaved inherited row.
	 */
	private function inheritedFire(FlowTimer $successor, FlowTimerFire $fire): FlowTimerFire {
		$row = new FlowTimerFire();
		$row->setTimerUuid((string)$successor->getUuid());
		$row->setRungKey((string)$fire->getRungKey());
		$row->setFiredAt($fire->getFiredAt());
		$row->setTransitionAction($fire->getTransitionAction());
		$row->setRecipientRoles($fire->getRecipientRoles());
		$row->setPriority($fire->getPriority());
		$row->setInherited(true);

		return $row;
	}//end inheritedFire()

	/**
	 * Cancel a set of open timers with a reason; never deletes.
	 *
	 * @param array<int, FlowTimer> $timers       The open timers.
	 * @param FlowTimerLedgerEntry  $cancellation The cancelled entry: the propagation source, why, and the clock.
	 *
	 * @return int How many were cancelled.
	 */
	private function cancelAll(array $timers, FlowTimerLedgerEntry $cancellation): int {
		$cancelled = 0;
		foreach ($timers as $timer) {
			if ($timer->isOpen() === true) {
				$this->cancelOne(timer: $timer, cancellation: $cancellation);
				$cancelled++;
			}
		}

		if ($cancelled > 0 && isset($timer) === true) {
			$this->projection()->project(timer: $timer);
		}

		return $cancelled;
	}//end cancelAll()

	/**
	 * Cancel one open timer: no fire moment, no running segment, persisted and recorded.
	 *
	 * @param FlowTimer            $timer        The open timer, mutated in place.
	 * @param FlowTimerLedgerEntry $cancellation The cancelled entry, without fire moments.
	 *
	 * @return void
	 */
	private function cancelOne(FlowTimer $timer, FlowTimerLedgerEntry $cancellation): void {
		$priorFireAt = $timer->getFireAt();
		$timer->setState(FlowTimer::STATE_CANCELLED);
		$timer->setCancelledAt($this->mutable(value: $cancellation->moment));
		$timer->setCancelReason($cancellation->reason);
		$timer->setRunningSince(null);
		$timer->setFireAt(null);
		$timer->setNextRungAt(null);
		$this->storage->timers->update($timer);
		$this->record(timer: $timer, entry: $cancellation->withFireMoments(prior: $priorFireAt, next: null));
	}//end cancelOne()

	/**
	 * Apply a fired expiry timer's outcome to its subject: a lifecycle timer's transition to its
	 * object ({@see LifecycleTimerOutcome}), or the outcome to a task subject.
	 *
	 * @param FlowTimer $timer The fired timer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	private function applyOutcome(FlowTimer $timer): void {
		$objects = $this->subjects->objects;
		if ($objects !== null && $objects->appliesTo(timer: $timer) === true) {
			$objects->apply(timer: $timer);
			return;
		}

		$this->applyTaskExpiry(timer: $timer);
	}//end applyOutcome()

	/**
	 * Apply a fired expiry timer's outcome to a task subject.
	 *
	 * An enforcing timer applies its own validated `onExpiry`. A
	 * non-enforcing expiry timer falls back to the SUBJECT TASK's declared
	 * `onTimeout` (task-expiry-and-outcomes D-4): {@see project()} nulls the
	 * task's `expires_at` once the last expiry timer fires, so without this
	 * fallback the sweep's task scan would never reach a timer-managed task.
	 *
	 * @param FlowTimer $timer The fired timer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/task-expiry-and-outcomes/spec.md#requirement-a-non-enforcing-expiry-timer-falls-back-to-the-tasks-declared-behaviour
	 */
	private function applyTaskExpiry(FlowTimer $timer): void {
		if ($timer->getSubjectType() !== 'task') {
			return;
		}

		$outcome = $this->projection()->subjectTask(timer: $timer)?->getOnTimeout();
		if ($timer->isEnforcing() === true) {
			$outcome = (string)$timer->getOnExpiry();
		}

		if ($outcome === null || $outcome === '') {
			return;
		}

		$this->applyTaskOutcome(timer: $timer, outcome: $this->expiryOutcome(timer: $timer, outcome: $outcome));
	}//end applyTaskExpiry()

	/**
	 * The outcome an expired timer applies to its task, with the trigger naming its basis.
	 *
	 * @param FlowTimer $timer   The fired timer.
	 * @param string    $outcome The outcome to apply.
	 *
	 * @return TimerOutcome The outcome and its trigger.
	 */
	private function expiryOutcome(FlowTimer $timer, string $outcome): TimerOutcome {
		$basis = 'task-declared onTimeout';
		if ($timer->isEnforcing() === true) {
			$basis = (string)$timer->getLegalEffect();
		}

		return new TimerOutcome(
			outcome: $outcome,
			trigger: new TaskTrigger(
				source: 'flow-timer:' . (string)$timer->getUuid(),
				reason: sprintf("Expiry timer '%s' (%s) reached its deadline.", (string)$timer->getUuid(), $basis)
			)
		);
	}//end expiryOutcome()

	/**
	 * Apply an expiry outcome to the timer's task subject; a task that closed concurrently
	 * or no longer exists is logged, never thrown.
	 *
	 * @param FlowTimer    $timer   The fired timer.
	 * @param TimerOutcome $outcome The outcome and its trigger.
	 *
	 * @return void
	 */
	private function applyTaskOutcome(FlowTimer $timer, TimerOutcome $outcome): void {
		try {
			$this->subjects->taskService->applyTimerOutcome(uuid: (string)$timer->getSubjectUuid(), outcome: $outcome);
		} catch (TaskConflictException $race) {
			// The task closed concurrently: nothing to do, the timer is cancelled by that close.
			$this->logger->info('[FlowTimerService] Expiry outcome not applied, task closed concurrently: ' . $race->getMessage());
		} catch (DoesNotExistException) {
			$this->logger->warning(
				'[FlowTimerService] Expiry timer fired for an absent task subject.',
				['timer' => $timer->getUuid(), 'subject' => $timer->getSubjectUuid()]
			);
		}
	}//end applyTaskOutcome()

	/**
	 * Derive a timer's deadline against the rungs already in its ledger.
	 *
	 * @param FlowTimer       $timer    The timer, mutated in place.
	 * @param WorkingCalendar $calendar The resolved calendar.
	 *
	 * @return void
	 */
	private function recomputeFromLedger(FlowTimer $timer, WorkingCalendar $calendar): void {
		$firedKeys = $this->firedKeys(timerUuid: (string)$timer->getUuid());
		$this->deadlines()->recompute(scope: new FlowTimerScope(timer: $timer, calendar: $calendar), firedKeys: $firedKeys);
	}//end recomputeFromLedger()

	/**
	 * Derive a timer's deadline against its ledger and persist it.
	 *
	 * @param FlowTimerScope $scope The timer and its calendar.
	 *
	 * @return FlowTimer The persisted timer.
	 */
	private function persistRecomputed(FlowTimerScope $scope): FlowTimer {
		$this->recomputeFromLedger(timer: $scope->timer, calendar: $scope->calendar);

		return $this->storage->timers->update($scope->timer);
	}//end persistRecomputed()

	/**
	 * Record a ledger entry for a persisted timer and project it.
	 *
	 * @param FlowTimer            $timer The persisted timer.
	 * @param FlowTimerLedgerEntry $entry The entry, with its fire moments.
	 *
	 * @return FlowTimer The same timer.
	 */
	private function recordAndProject(FlowTimer $timer, FlowTimerLedgerEntry $entry): FlowTimer {
		$this->record(timer: $timer, entry: $entry);
		$this->projection()->project(timer: $timer);

		return $timer;
	}//end recordAndProject()

	/**
	 * Rung keys already in a timer's ledger.
	 *
	 * @param string $timerUuid The timer uuid.
	 *
	 * @return array<int, string> The keys.
	 */
	private function firedKeys(string $timerUuid): array {
		$keys = [];
		foreach ($this->storage->fires->findByTimer(timerUuid: $timerUuid) as $fire) {
			$keys[] = (string)$fire->getRungKey();
		}

		return $keys;
	}//end firedKeys()

	/**
	 * Append one history row.
	 *
	 * @param FlowTimer            $timer The timer.
	 * @param FlowTimerLedgerEntry $entry The row.
	 *
	 * @return void
	 */
	private function record(FlowTimer $timer, FlowTimerLedgerEntry $entry): void {
		$event = new FlowTimerEvent();
		$event->setTimerUuid((string)$timer->getUuid());
		$event->setType($entry->type);
		$event->setActor($entry->actor);
		$event->setReason($entry->reason);
		$event->setPriorFireAt($entry->priorFireAt());
		$event->setNewFireAt($entry->newFireAt());
		$event->setDaysImpact($entry->impact());
		$event->setBasis((new FlowTimerValues())->stringOrNull(value: $entry->basis()));
		$this->explain(event: $event, timer: $timer);
		$event->setCreated($this->mutable(value: $entry->moment));
		$this->storage->events->insert($event);
	}//end record()

	/**
	 * The ledger carries the explanation, not just the timer. A timer holds one
	 * deadline; an auditor reading why a term ended on Tuesday a year later is
	 * reading the ledger.
	 *
	 * @param FlowTimerEvent $event The history row, mutated in place.
	 * @param FlowTimer      $timer The timer.
	 *
	 * @return void
	 */
	private function explain(FlowTimerEvent $event, FlowTimer $timer): void {
		$event->setUnrolledAt($timer->getUnrolledAt());
		$event->setRolledBy($timer->getRolledBy());
		$event->setTimeZone($this->ledgerZone(timer: $timer));
	}//end explain()

	/**
	 * The zone of the calendar a timer counts in, for its ledger row, or null
	 * when the calendar cannot be resolved: the row is still written, since
	 * the history matters more than its local dates (calendar-time-zone 2.3).
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return string|null The IANA zone.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function ledgerZone(FlowTimer $timer): ?string {
		try {
			return $this->scope(timer: $timer)->calendar->getTimezone();
		} catch (Throwable) {
			return null;
		}
	}//end ledgerZone()

	/**
	 * Run a mutation in one transaction.
	 *
	 * @param callable(): FlowTimer $mutation The mutation.
	 *
	 * @return FlowTimer The result.
	 *
	 * @throws Throwable The mutation's failure, after rollback.
	 */
	private function transactional(callable $mutation): FlowTimer {
		$this->storage->db->beginTransaction();
		try {
			$result = $mutation();
			$this->storage->db->commit();

			return $result;
		} catch (Throwable $failure) {
			$this->storage->db->rollBack();
			throw $failure;
		}
	}//end transactional()

	/**
	 * The clock instant as an immutable.
	 *
	 * @param DateTimeInterface|null $now The injected clock, or null for the real one.
	 *
	 * @return DateTimeImmutable Now.
	 */
	private function instant(?DateTimeInterface $now): DateTimeImmutable {
		return (new FlowTimerValues())->instant(now: $now);
	}//end instant()

	/**
	 * A mutable copy, as the entities store.
	 *
	 * @param DateTimeInterface $value The instant.
	 *
	 * @return DateTime The copy.
	 */
	private function mutable(DateTimeInterface $value): DateTime {
		return (new FlowTimerValues())->mutable(value: $value);
	}//end mutable()

	/**
	 * The timer and its resolved calendar.
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return FlowTimerScope The scope.
	 */
	private function scope(FlowTimer $timer): FlowTimerScope {
		$calendar = WorkingCalendarScope::ofTimer(timer: $timer)->calendarFrom(calendars: $this->arithmetic->calendars);
		return new FlowTimerScope(timer: $timer, calendar: $calendar);
	}//end scope()

	/**
	 * The builder of timer rows.
	 *
	 * @return FlowTimerFactory The factory.
	 */
	private function factory(): FlowTimerFactory {
		return new FlowTimerFactory(arithmetic: $this->arithmetic);
	}//end factory()

	/**
	 * The deadline derivation.
	 *
	 * @return FlowTimerDeadlines The deadlines.
	 */
	private function deadlines(): FlowTimerDeadlines {
		return new FlowTimerDeadlines(calculator: $this->arithmetic->calculator, ladder: $this->arithmetic->ladder);
	}//end deadlines()

	/**
	 * The projection onto the subject task.
	 *
	 * @return FlowTimerProjection The projection.
	 */
	private function projection(): FlowTimerProjection {
		return new FlowTimerProjection(timers: $this->storage->timers, tasks: $this->subjects->tasks, logger: $this->logger);
	}//end projection()
}//end class
