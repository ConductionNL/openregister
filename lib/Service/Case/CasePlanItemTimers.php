<?php

/**
 * Plan-item deadlines on the shared clock.
 *
 * The case layer keeps no clock of its own. An item that becomes active
 * with a `dueAt` arms an advisory `due` timer on {@see FlowTimerService};
 * one with an `expiresAt` arms an `expiry` timer, enforcing (terminate the
 * item) only when the plan settings list the item under `statutory`, the
 * core's own rule for an enforcing outcome. Reaching a terminal state
 * cancels the item's open timers. The core decides WHEN; this class only
 * decides what a deadline means for an item. Nothing here ever blocks a
 * transition: a refused arm or cancel is logged. A refused arm of a statutory
 * (`wettelijk`) expiry is also marked ({@see UnarmedTimerMarkers}), because an
 * item that is active past a legal term with nothing to end it is not a log
 * line to move on from: {@see CasePlanTimerRearm} arms it again, or enforces
 * the expiry when the term has passed meanwhile.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Event\FlowTimerFiredEvent;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Arms, cancels and interprets the timers of plan items.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
class CasePlanItemTimers implements CasePlanItemTimersInterface {

	/**
	 * The timer subject type of a plan item.
	 */
	public const SUBJECT_TYPE = CaseItemTimerArming::SUBJECT_TYPE;

	/**
	 * The enforcing outcome of a statutory item's expiry.
	 */
	public const ON_EXPIRY = CaseItemTimerArming::ON_EXPIRY;

	/**
	 * The actor recorded on cancellations.
	 */
	private const ACTOR = 'case-plan';

	/**
	 * What {@see rearmStatutoryExpiry()} did.
	 */
	public const REARM_ARMED = 'armed';

	public const REARM_OVERDUE = 'overdue';

	public const REARM_NONE = 'none';

	public const REARM_FAILED = 'failed';

	/**
	 * Arms one deadline on the clock and reports a refusal.
	 *
	 * @var CaseItemTimerArming
	 */
	private readonly CaseItemTimerArming $arming;

	/**
	 * Constructor.
	 *
	 * @param FlowTimerService $timers The one clock.
	 * @param LoggerInterface $logger Failure reporting.
	 * @param UnarmedTimerMarkers|null $markers Where an item whose statutory expiry could not be armed is remembered.
	 */
	public function __construct(
		private readonly FlowTimerService $timers,
		private readonly LoggerInterface $logger,
		?UnarmedTimerMarkers $markers = null,
	) {
		$this->arming = new CaseItemTimerArming(timers: $timers, logger: $logger, markers: $markers);
	}//end __construct()

	/**
	 * Arm the timers of an item that just became active.
	 *
	 * @param CaseItem     $item The item.
	 * @param FlowTimerAct $act  The identity that moved it and the clock.
	 *
	 * @return int How many timers were armed.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	#[\Override]
	public function onEntered(CaseItem $item, FlowTimerAct $act): int {
		return $this->armDeadlines(item: $item, act: $act);
	}//end onEntered()

	/**
	 * Arm a timer for each deadline the item carries; a passed one arms none.
	 *
	 * @param CaseItem     $item The item that became active.
	 * @param FlowTimerAct $act  The arming identity and the moment of entry.
	 *
	 * @return integer How many timers were armed (0..2).
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function armDeadlines(CaseItem $item, FlowTimerAct $act): int {
		$deadlines = array_filter([FlowTimer::PURPOSE_DUE => $item->getDueAt(), FlowTimer::PURPOSE_EXPIRY => $item->getExpiresAt()]);
		$armed = 0;
		foreach ($deadlines as $purpose => $deadline) {
			if ($this->arming->arm(due: new CaseItemDeadline(item: $item, purpose: (string)$purpose, deadline: $deadline), act: $act) === true) {
				$armed++;
			}
		}

		return $armed;
	}//end armDeadlines()

	/**
	 * Mark an active item for the re-arm pass when it carries a statutory expiry.
	 *
	 * For an item that already existed when its plan was ensured again: its first arm may have failed, and
	 * nothing else would look at it. The pass drops the marker at once for an item whose timer is running.
	 *
	 * @param CaseItem $item The active item.
	 *
	 * @return bool True when the item was marked.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function markIfStatutory(CaseItem $item): bool {
		if ($this->hasStatutoryExpiry(item: $item) === false) {
			return false;
		}

		$this->arming->mark(item: $item);

		return true;
	}//end markIfStatutory()

	/**
	 * Arm the statutory expiry of an item that is active without one, again.
	 *
	 * Called by {@see CasePlanTimerRearm} for an item the first arm failed
	 * for. Nothing is armed for an item that has no statutory expiry, and
	 * nothing for one whose term has already passed: that one is reported as
	 * overdue for the caller to enforce.
	 *
	 * @param CaseItem     $item The item.
	 * @param FlowTimerAct $act  The arming identity and the moment of the pass.
	 *
	 * @return string One of the REARM_* constants.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function rearmStatutoryExpiry(CaseItem $item, FlowTimerAct $act): string {
		if ($this->hasStatutoryExpiry(item: $item) === false) {
			return self::REARM_NONE;
		}

		$expires = $item->getExpiresAt();
		if ($expires->getTimestamp() <= $act->now->getTimestamp()) {
			return self::REARM_OVERDUE;
		}

		if ($this->arming->arm(due: new CaseItemDeadline(item: $item, purpose: FlowTimer::PURPOSE_EXPIRY, deadline: $expires), act: $act) === true) {
			return self::REARM_ARMED;
		}

		return self::REARM_FAILED;
	}//end rearmStatutoryExpiry()


	/**
	 * Cancel the open timers of an item that reached a terminal state.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return int How many timers were cancelled.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	#[\Override]
	public function onTerminal(CaseItem $item): int {
		$reason = sprintf("Plan item '%s' is %s.", (string)$item->getItemKey(), (string)$item->getState());
		try {
			$uuid = (string)$item->getUuid();

			return $this->timers->cancelForSubject(
				subject: new TimerSubjectRef(type: self::SUBJECT_TYPE, uuid: $uuid),
				change: new TimerChange(reason: $reason, actor: self::ACTOR)
			);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[CasePlanItemTimers] Could not cancel a plan item\'s timers; the sweep will find them moot: ' . $failure->getMessage(),
				['item' => $item->getUuid(), 'exception' => $failure]
			);

			return 0;
		}
	}//end onTerminal()

	/**
	 * The item an expiry should terminate, if any: only an enforcing expiry
	 * whose subject is a plan item.
	 *
	 * @param FlowTimerFiredEvent $event The fired timer.
	 *
	 * @return string|null The item uuid, or null.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	#[\Override]
	public function itemToTerminate(FlowTimerFiredEvent $event): ?string {
		$timer = $event->getTimer();
		if (self::isEnforcingItemExpiry(event: $event) === false) {
			return null;
		}

		$uuid = trim((string)$timer->getSubjectUuid());
		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end itemToTerminate()

	/**
	 * Whether an expiry fired on a plan item and enforces.
	 *
	 * @param FlowTimerFiredEvent $event The fired timer.
	 *
	 * @return bool True for an enforcing expiry whose subject is a plan item.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private static function isEnforcingItemExpiry(FlowTimerFiredEvent $event): bool {
		$timer = $event->getTimer();

		return $event->getKind() === FlowTimerFiredEvent::KIND_EXPIRY
			&& $timer->getSubjectType() === self::SUBJECT_TYPE
			&& $timer->isEnforcing() === true;
	}//end isEnforcingItemExpiry()

	/**
	 * Whether an item carries an expiry that is statutory.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return bool True when it has an expiry and its key is in the plan's statutory list.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function hasStatutoryExpiry(CaseItem $item): bool {
		return $item->getExpiresAt() !== null && $this->arming->legalEffect(item: $item, purpose: FlowTimer::PURPOSE_EXPIRY) === FlowTimer::LEGAL_WETTELIJK;
	}//end hasStatutoryExpiry()

}//end class
