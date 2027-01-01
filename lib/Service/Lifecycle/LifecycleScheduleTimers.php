<?php

/**
 * The timer commands of the lifecycle schedule: arm, re-arm, cancel and the object's open timers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;

/**
 * Turns a lifecycle schedule step into timer engine calls, as the lifecycle actor.
 *
 * A timer runs one calendar day from an anchor one day before its moment, because a term is at least one unit long.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleScheduleTimers {

	/**
	 * Constructor.
	 *
	 * @param FlowTimerService         $timers The timer engine.
	 * @param FlowTimerMapperInterface $store  Reads the object's open timers.
	 */
	public function __construct(
		private readonly FlowTimerService $timers,
		private readonly FlowTimerMapperInterface $store,
	) {
	}//end __construct()

	/**
	 * Arm the transition's timer.
	 *
	 * @param LifecycleScheduleStep $step   The step.
	 * @param DateTimeImmutable     $moment When it fires.
	 *
	 * @return string Always `armed`.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function arm(LifecycleScheduleStep $step, DateTimeImmutable $moment): string {
		$act = new FlowTimerAct(actor: FlowTimerAct::ACTOR_LIFECYCLE, now: $step->now, origin: FlowTimerAct::ORIGIN_LIFECYCLE);
		$this->timers->arm(config: $this->config(step: $step, moment: $moment), act: $act);

		return 'armed';
	}//end arm()

	/**
	 * Supersede the transition's timer with one at the moved moment.
	 *
	 * @param LifecycleScheduleStep $step   The step, its timer set.
	 * @param DateTimeImmutable     $moment The moved moment.
	 *
	 * @return string Always `rearmed`.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function rearm(LifecycleScheduleStep $step, DateTimeImmutable $moment): string {
		$this->timers->supersede(
			move: new TimerAnchorMove(uuid: (string)$step->timer?->getUuid(), anchorEventAt: $this->anchorOf(moment: $moment)),
			change: new TimerChange(reason: 'The transition\'s date moved.', actor: FlowTimerAct::ACTOR_LIFECYCLE, now: $step->now)
		);

		return 'rearmed';
	}//end rearm()

	/**
	 * Cancel the step's lifecycle timer.
	 *
	 * @param LifecycleScheduleStep $step   The step, its timer set.
	 * @param string                $reason Why.
	 *
	 * @return string Always `cancelled`.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function cancel(LifecycleScheduleStep $step, string $reason): string {
		$this->timers->cancelTimer(
			decision: new TimerDecision(uuid: (string)$step->timer?->getUuid(), reason: $reason),
			change: new TimerChange(reason: $reason, actor: FlowTimerAct::ACTOR_LIFECYCLE, now: $step->now)
		);

		return 'cancelled';
	}//end cancel()

	/**
	 * The object's armed lifecycle timers, by the transition they fire.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array<string, FlowTimer> The timers.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function open(string $uuid): array {
		$open = [];
		$timers = $this->store->findBySubject(subject: new TimerSubject(type: 'object', uuid: $uuid), states: [FlowTimer::STATE_ARMED]);
		foreach ($timers as $timer) {
			$name = (($timer->getMetadata() ?? [])[LifecycleScheduleReconciler::METADATA_TRANSITION] ?? null);
			if (is_string($name) === true && $name !== '') {
				$open[$name] = $timer;
			}
		}

		return $open;
	}//end open()

	/**
	 * The arm configuration of a lifecycle timer.
	 *
	 * @param LifecycleScheduleStep $step   The object and the transition.
	 * @param DateTimeImmutable     $moment When it fires.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private function config(LifecycleScheduleStep $step, DateTimeImmutable $moment): array {
		return [
			'subjectType' => 'object',
			'subjectUuid' => (string)$step->object->getUuid(),
			'organisation' => $step->object->getOrganisation(),
			'appId' => 'openregister',
			'title' => sprintf('Lifecycle transition %s', $step->name),
			'purpose' => FlowTimer::PURPOSE_EXPIRY,
			'legalEffect' => FlowTimer::LEGAL_NONE,
			'onExpiry' => 'transition:' . $step->name,
			'sla' => ['value' => 1, 'unit' => 'calendarDays'],
			'anchorEventAt' => $this->anchorOf(moment: $moment),
			'metadata' => [LifecycleScheduleReconciler::METADATA_TRANSITION => $step->name, 'schema' => (string)$step->object->getSchema()],
		];
	}//end config()

	/**
	 * The anchor one calendar day before the moment, in UTC.
	 *
	 * The timer walks its one calendar day in UTC, the zone Nextcloud runs PHP in and the
	 * zone a stored anchor is read back in. Subtracting the day in the moment's own zone
	 * would land an hour off across a DST change, so the timer would fire at the wrong
	 * moment and the reconciler would re-arm it on every save.
	 *
	 * @param DateTimeImmutable $moment When the timer fires.
	 *
	 * @return DateTimeImmutable The anchor.
	 */
	private function anchorOf(DateTimeImmutable $moment): DateTimeImmutable {
		return $moment->setTimezone(new DateTimeZone('UTC'))->modify('-1 day');
	}//end anchorOf()
}//end class
