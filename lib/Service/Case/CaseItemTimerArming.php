<?php

/**
 * Arms one plan-item deadline on the shared clock.
 *
 * Builds the timer configuration whose deadline lands exactly on the item's
 * `dueAt` or `expiresAt`, hands it to {@see FlowTimerService}, and reports a
 * refusal without throwing. A refused or already-passed statutory expiry is
 * marked ({@see UnarmedTimerMarkers}) for the re-arm pass. Split out of
 * {@see CasePlanItemTimers}, which decides when an item's timers are armed
 * or cancelled.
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use Throwable;

/**
 * Arms one plan-item deadline and reports a refused arm.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
final class CaseItemTimerArming {

	/**
	 * The timer subject type of a plan item.
	 */
	public const SUBJECT_TYPE = 'case-item';

	/**
	 * The enforcing outcome of a statutory item's expiry.
	 */
	public const ON_EXPIRY = 'transition:terminate';

	/**
	 * The actor recorded on cancellations.
	 */
	private const ACTOR = 'case-plan';

	/**
	 * Constructor.
	 *
	 * @param FlowTimerService   $timers    The one clock.
	 * @param CaseTimerReporting $reporting The log and the unarmed-timer markers.
	 */
	public function __construct(
		private readonly FlowTimerService $timers,
		private readonly CaseTimerReporting $reporting,
	) {

	}//end __construct()

	/**
	 * Cancel the open timers of an item that reached a terminal state; a
	 * refused cancel is logged, never thrown.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return int How many timers were cancelled.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function cancel(CaseItem $item): int {
		$reason = sprintf("Plan item '%s' is %s.", (string)$item->getItemKey(), (string)$item->getState());
		try {
			$uuid = (string)$item->getUuid();

			return $this->timers->cancelForSubject(
				subject: new TimerSubjectRef(type: self::SUBJECT_TYPE, uuid: $uuid),
				change: new TimerChange(reason: $reason, actor: self::ACTOR)
			);
		} catch (Throwable $failure) {
			$this->reporting->logger->warning(
				'[CasePlanItemTimers] Could not cancel a plan item\'s timers; the sweep will find them moot: ' . $failure->getMessage(),
				['item' => $item->getUuid(), 'exception' => $failure]
			);

			return 0;
		}
	}//end cancel()

	/**
	 * Arm one timer whose deadline lands exactly on `$deadline`: the budget
	 * is a whole number of hours (calendar days past the hour bound), and the
	 * anchor is set back so anchor + budget is the deadline.
	 *
	 * @param CaseItemDeadline $due The item, `due` or `expiry`, and the moment.
	 * @param FlowTimerAct     $act The arming identity and the clock.
	 *
	 * @return boolean True when armed.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function arm(CaseItemDeadline $due, FlowTimerAct $act): bool {
		$seconds = ($due->deadline->getTimestamp() - $act->now->getTimestamp());
		if ($seconds <= 0) {
			$this->passedBeforeEntry(item: $due->item, purpose: $due->purpose);

			return false;
		}

		$config = $this->configFor(due: $due, seconds: $seconds);

		return $this->submit(run: new CaseTimerArmRun(item: $due->item, config: $config, actor: $act->actor));
	}//end arm()

	/**
	 * A deadline that passed before the item became active arms nothing; a
	 * statutory term that ran out meanwhile still has to be enforced, so it is
	 * marked, and the re-arm pass (which enforces an overdue term) ends the
	 * item as a fired timer would have.
	 *
	 * @param CaseItem $item The item.
	 * @param string $purpose `due` or `expiry`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function passedBeforeEntry(CaseItem $item, string $purpose): void {
		$this->reporting->logger->info(
			'[CasePlanItemTimers] A plan item became active after its deadline; no timer is armed.',
			['item' => $item->getUuid(), 'purpose' => $purpose]
		);

		if ($purpose === FlowTimer::PURPOSE_EXPIRY && $this->legalEffect(item: $item, purpose: $purpose) === FlowTimer::LEGAL_WETTELIJK) {
			$this->mark(item: $item);
		}
	}//end passedBeforeEntry()

	/**
	 * The timer configuration whose deadline lands exactly on `$deadline`.
	 *
	 * @param CaseItemDeadline $due     The item, `due` or `expiry`, and the moment.
	 * @param int              $seconds How far ahead it is.
	 *
	 * @return array<string, mixed> The configuration the clock arms.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function configFor(CaseItemDeadline $due, int $seconds): array {
		$config = [
			'subjectType' => self::SUBJECT_TYPE,
			'subjectUuid' => (string)$due->item->getUuid(),
			'purpose' => $due->purpose,
			'legalEffect' => $this->legalEffect(item: $due->item, purpose: $due->purpose),
		];
		$config += self::timing(due: $due, seconds: $seconds);
		$config += self::labels(item: $due->item);
		if ($config['legalEffect'] === FlowTimer::LEGAL_WETTELIJK) {
			$config['onExpiry'] = self::ON_EXPIRY;
		}

		return $config;
	}//end configFor()

	/**
	 * The budget and anchor of a timer: a whole number of hours (calendar
	 * days past the hour bound), the anchor set back so anchor + budget is
	 * the deadline.
	 *
	 * @param CaseItemDeadline $due The item, `due` or `expiry`, and the moment.
	 * @param int $seconds How far ahead it is.
	 *
	 * @return array{sla: array{value: int, unit: string}, anchorEvent: string, anchorEventAt: string} The timing keys.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private static function timing(CaseItemDeadline $due, int $seconds): array {
		$unit = SlaCalculatorInterface::UNIT_HOURS;
		$step = 3600;
		if ((int)ceil($seconds / 3600) > SlaCalculatorInterface::MAX_VALUE) {
			$unit = SlaCalculatorInterface::UNIT_CALENDAR_DAYS;
			$step = 86400;
		}

		$value = max(SlaCalculatorInterface::MIN_VALUE, (int)ceil($seconds / $step));
		$anchor = DateTimeImmutable::createFromInterface($due->deadline)->modify(sprintf('-%d seconds', $value * $step));

		return [
			'sla' => ['value' => $value, 'unit' => $unit],
			'anchorEvent' => 'case.item.active',
			'anchorEventAt' => $anchor->format(DATE_ATOM),
		];
	}//end timing()

	/**
	 * What a timer says about its item: the app, a title and where it belongs.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return array{appId: string, title: string, metadata: array<string, mixed>} The label keys.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private static function labels(CaseItem $item): array {
		return [
			'appId' => 'openregister',
			'title' => (string)($item->getName() ?? $item->getItemKey()),
			'metadata' => ['objectUuid' => $item->getObjectUuid(), 'itemKey' => $item->getItemKey()],
		];
	}//end labels()

	/**
	 * Hand a configuration to the clock; a refusal is reported, never thrown.
	 *
	 * @param CaseTimerArmRun $run The item, the configuration and the arming identity.
	 *
	 * @return bool True when armed.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function submit(CaseTimerArmRun $run): bool {
		try {
			$this->timers->arm(config: $run->config, act: new FlowTimerAct(actor: $run->actor, now: new DateTimeImmutable()));

			return true;
		} catch (Throwable $failure) {
			$this->reportRefused(run: $run, failure: $failure);

			return false;
		}
	}//end submit()

	/**
	 * Report a refused arm. The transition is already committed and the
	 * caller swallows an exception raised from here
	 * (CasePlanStateMachine::flushEvents()), so this cannot fail it. What it
	 * can do for a statutory timer is say loudly that the item is active
	 * without the timer that enforces its expiry, and leave a durable marker
	 * the re-arm job acts on.
	 *
	 * @param CaseTimerArmRun $run     The item and the refused configuration.
	 * @param Throwable       $failure Why.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private function reportRefused(CaseTimerArmRun $run, Throwable $failure): void {
		if ($run->config['legalEffect'] === FlowTimer::LEGAL_WETTELIJK) {
			$this->mark(item: $run->item);
			$this->reporting->logger->error(self::unarmedMessage(run: $run, failure: $failure), self::unarmedContext(run: $run, failure: $failure));

			return;
		}

		$this->reporting->logger->warning(
			'[CasePlanItemTimers] A plan-item timer was refused; the transition stands: ' . $failure->getMessage(),
			['item' => $run->item->getUuid(), 'purpose' => $run->purpose(), 'exception' => $failure]
		);
	}//end reportRefused()

	/**
	 * The loud message of an item left active without its statutory timer.
	 *
	 * @param CaseTimerArmRun $run     The item and the refused `due` or `expiry` configuration.
	 * @param Throwable       $failure Why the arm was refused.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private static function unarmedMessage(CaseTimerArmRun $run, Throwable $failure): string {
		$item = $run->item;
		return sprintf(
			'[CasePlanItemTimers] Plan item %s of case object %s is active WITHOUT its statutory (%s) %s timer: '
			. 'the term will not run until the re-arm pass arms it. %s',
			(string)$item->getItemKey(),
			(string)$item->getObjectUuid(),
			FlowTimer::LEGAL_WETTELIJK,
			$run->purpose(),
			$failure->getMessage()
		);
	}//end unarmedMessage()

	/**
	 * The log context of an item left active without its statutory timer.
	 *
	 * @param CaseTimerArmRun $run     The item and the refused `due` or `expiry` configuration.
	 * @param Throwable       $failure Why the arm was refused.
	 *
	 * @return array<string, mixed> The context.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	private static function unarmedContext(CaseTimerArmRun $run, Throwable $failure): array {
		return [
			'item' => $run->item->getUuid(),
			'case' => $run->item->getObjectUuid(),
			'legalEffect' => FlowTimer::LEGAL_WETTELIJK,
			'purpose' => $run->purpose(),
			'exception' => $failure,
		];
	}//end unarmedContext()

	/**
	 * Remember that an item lacks its statutory expiry timer.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function mark(CaseItem $item): void {
		if ($this->reporting->markers === null || $this->reporting->markers->add(itemUuid: (string)$item->getUuid()) === true) {
			return;
		}

		$this->reporting->logger->error(
			'[CasePlanItemTimers] The marker of an item without its statutory timer could not be stored; nothing will arm it again.',
			['item' => $item->getUuid(), 'case' => $item->getObjectUuid()]
		);
	}//end mark()

	/**
	 * A due date advises; an expiry enforces only on a statutory item and
	 * otherwise counts as a service norm.
	 *
	 * @param CaseItem $item The item.
	 * @param string $purpose `due` or `expiry`.
	 *
	 * @return string The legal effect.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function legalEffect(CaseItem $item, string $purpose): string {
		if ($purpose === FlowTimer::PURPOSE_DUE) {
			return FlowTimer::LEGAL_NONE;
		}

		$statutory = ($item->getPlanSettings()['statutory'] ?? []);
		if (is_array($statutory) === true && in_array($item->getItemKey(), $statutory, true) === true) {
			return FlowTimer::LEGAL_WETTELIJK;
		}

		return FlowTimer::LEGAL_SERVICENORM;
	}//end legalEffect()
}//end class
