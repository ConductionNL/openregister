<?php

/**
 * Keeps an object's lifecycle timers in step with its `firesAt` transitions.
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
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;

/**
 * Arms, re-arms and cancels the timers that fire `firesAt` transitions (design D-2).
 *
 * One armed timer per object and transition, while the object is in one of the
 * transition's `from` states and the named date is set. The timer's moment is
 * the date: a `date-time` value as written, a `date` at the start of the next
 * day (the date has passed once the whole day has). The timer runs one
 * calendar day from an anchor one day before that moment, because a term is
 * at least one unit long.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleScheduleReconciler {

	/**
	 * The metadata key naming the transition a lifecycle timer fires.
	 */
	public const METADATA_TRANSITION = 'lifecycleTransition';

	/**
	 * Constructor.
	 *
	 * @param FlowTimerService         $timers  The timer engine.
	 * @param FlowTimerMapperInterface $store   Reads the object's open timers.
	 * @param LifecycleFireMoment|null $moments Reads date values; null reads them in the server's zone.
	 */
	public function __construct(
		private readonly FlowTimerService $timers,
		private readonly FlowTimerMapperInterface $store,
		private ?LifecycleFireMoment $moments = null,
	) {
	}//end __construct()

	/**
	 * The `firesAt` transitions of a lifecycle annotation, by name.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-lifecycle` block.
	 *
	 * @return array<string, array{from: array<int, string>, firesAt: string}> The scheduled transitions.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function scheduled(array $annotation): array {
		$transitions = ($annotation['transitions'] ?? []);
		if (is_array($transitions) === false || isset($annotation['graph']) === true) {
			return [];
		}

		$scheduled = [];
		foreach ($transitions as $name => $spec) {
			if (is_array($spec) === false || is_string($spec['firesAt'] ?? null) === false) {
				continue;
			}

			$scheduled[(string)$name] = [
				'from' => array_values(array_map('strval', (array)($spec['from'] ?? []))),
				'firesAt' => $spec['firesAt'],
			];
		}

		return $scheduled;
	}//end scheduled()

	/**
	 * Bring the object's lifecycle timers in step with the object as written.
	 *
	 * @param ObjectEntity         $object     The object after the write.
	 * @param array<string, mixed> $annotation The schema's `x-openregister-lifecycle` block.
	 * @param array<mixed, mixed>  $properties The schema's properties, for the date formats.
	 * @param DateTimeImmutable    $now        The clock.
	 *
	 * @return array<string, string> What happened per transition: armed, rearmed, cancelled or kept.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function reconcile(ObjectEntity $object, array $annotation, array $properties, DateTimeImmutable $now): array {
		$scheduled = $this->scheduled(annotation: $annotation);
		if ($scheduled === []) {
			return [];
		}

		$open = $this->openTimers(uuid: (string)$object->getUuid());

		$data = $object->getObject();
		$state = $data[(string)($annotation['field'] ?? '')] ?? null;
		$done = [];
		foreach ($scheduled as $name => $spec) {
			$moment = null;
			if (in_array($state, $spec['from'], true) === true) {
				$moment = $this->moments()->of(value: ($data[$spec['firesAt']] ?? null), format: ($properties[$spec['firesAt']]['format'] ?? null));
			}

			$done[$name] = $this->step(object: $object, name: $name, moment: $moment, timer: ($open[$name] ?? null), now: $now);
			unset($open[$name]);
		}

		// A timer for a transition that dropped its firesAt, while another one still declares it.
		foreach ($open as $name => $timer) {
			$done[$name] = $this->cancel(timer: $timer, reason: 'The transition no longer declares firesAt.', now: $now);
		}

		return $done;
	}//end reconcile()

	/**
	 * One transition's step: arm, re-arm, cancel or keep.
	 *
	 * @param ObjectEntity                $object The object.
	 * @param string                      $name   The transition.
	 * @param DateTimeImmutable|null      $moment When it should fire, or null when it should not.
	 * @param FlowTimer|null              $timer  Its open timer, if any.
	 * @param DateTimeImmutable           $now    The clock.
	 *
	 * @return string What happened.
	 */
	private function step(ObjectEntity $object, string $name, ?DateTimeImmutable $moment, ?FlowTimer $timer, DateTimeImmutable $now): string {
		if ($moment === null) {
			if ($timer === null) {
				return 'kept';
			}

			return $this->cancel(timer: $timer, reason: 'The object left the transition\'s source states or its date was cleared.', now: $now);
		}

		if ($timer === null) {
			$this->timers->arm(config: $this->config(object: $object, name: $name, moment: $moment), act: new FlowTimerAct(
				actor: FlowTimerAct::ACTOR_LIFECYCLE,
				now: $now,
				origin: FlowTimerAct::ORIGIN_LIFECYCLE
			));
			return 'armed';
		}

		if ($timer->getFireAt() !== null && $timer->getFireAt()->getTimestamp() === $moment->getTimestamp()) {
			return 'kept';
		}

		$this->timers->supersede(
			move: new TimerAnchorMove(uuid: (string)$timer->getUuid(), anchorEventAt: $this->anchorOf(moment: $moment)),
			change: new TimerChange(reason: 'The transition\'s date moved.', actor: FlowTimerAct::ACTOR_LIFECYCLE, now: $now)
		);

		return 'rearmed';
	}//end step()

	/**
	 * Cancel a lifecycle timer.
	 *
	 * @param FlowTimer         $timer  The timer.
	 * @param string            $reason Why.
	 * @param DateTimeImmutable $now    The clock.
	 *
	 * @return string Always `cancelled`.
	 */
	private function cancel(FlowTimer $timer, string $reason, DateTimeImmutable $now): string {
		$this->timers->cancelTimer(
			decision: new TimerDecision(uuid: (string)$timer->getUuid(), reason: $reason),
			change: new TimerChange(reason: $reason, actor: FlowTimerAct::ACTOR_LIFECYCLE, now: $now)
		);

		return 'cancelled';
	}//end cancel()

	/**
	 * The object's armed lifecycle timers, by the transition they fire.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array<string, FlowTimer> The timers.
	 */
	private function openTimers(string $uuid): array {
		$open = [];
		$timers = $this->store->findBySubject(subject: new TimerSubject(type: 'object', uuid: $uuid), states: [FlowTimer::STATE_ARMED]);
		foreach ($timers as $timer) {
			$name = (($timer->getMetadata() ?? [])[self::METADATA_TRANSITION] ?? null);
			if (is_string($name) === true && $name !== '') {
				$open[$name] = $timer;
			}
		}

		return $open;
	}//end openTimers()

	/**
	 * The arm configuration of a lifecycle timer.
	 *
	 * @param ObjectEntity      $object The object.
	 * @param string            $name   The transition.
	 * @param DateTimeImmutable $moment When it fires.
	 *
	 * @return array<string, mixed> The configuration.
	 */
	private function config(ObjectEntity $object, string $name, DateTimeImmutable $moment): array {
		return [
			'subjectType' => 'object',
			'subjectUuid' => (string)$object->getUuid(),
			'organisation' => $object->getOrganisation(),
			'appId' => 'openregister',
			'title' => sprintf('Lifecycle transition %s', $name),
			'purpose' => FlowTimer::PURPOSE_EXPIRY,
			'legalEffect' => FlowTimer::LEGAL_NONE,
			'onExpiry' => 'transition:' . $name,
			'sla' => ['value' => 1, 'unit' => 'calendarDays'],
			'anchorEventAt' => $this->anchorOf(moment: $moment),
			'metadata' => [self::METADATA_TRANSITION => $name, 'schema' => (string)$object->getSchema()],
		];
	}//end config()

	/**
	 * The anchor one calendar day before the moment.
	 *
	 * @param DateTimeImmutable $moment When the timer fires.
	 *
	 * @return DateTimeImmutable The anchor.
	 */
	private function anchorOf(DateTimeImmutable $moment): DateTimeImmutable {
		return $moment->modify('-1 day');
	}//end anchorOf()

	/**
	 * The date reader, in the server's zone unless one was given.
	 *
	 * @return LifecycleFireMoment The reader.
	 */
	private function moments(): LifecycleFireMoment {
		if ($this->moments === null) {
			$this->moments = new LifecycleFireMoment();
		}

		return $this->moments;
	}//end moments()
}//end class
