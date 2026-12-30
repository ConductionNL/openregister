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
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCP\IConfig;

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
	 * The timer commands, built on first use.
	 *
	 * @var LifecycleScheduleTimers|null
	 */
	private ?LifecycleScheduleTimers $commands = null;

	/**
	 * Constructor.
	 *
	 * @param FlowTimerService         $timers  The timer engine.
	 * @param FlowTimerMapperInterface $store   Reads the object's open timers.
	 * @param LifecycleFireMoment|null $moments Reads date values; null reads them in the instance's default time zone.
	 * @param IConfig|null             $config  Holds the instance's `default_timezone`.
	 */
	public function __construct(
		private readonly FlowTimerService $timers,
		private readonly FlowTimerMapperInterface $store,
		private ?LifecycleFireMoment $moments = null,
		private readonly ?IConfig $config = null,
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
			$entry = $this->scheduledEntry(spec: $spec);
			if ($entry !== null) {
				$scheduled[(string)$name] = $entry;
			}
		}

		return $scheduled;
	}//end scheduled()

	/**
	 * One transition's source states and date property, or null when it declares no `firesAt`.
	 *
	 * @param mixed $spec The transition declaration.
	 *
	 * @return array{from: array<int, string>, firesAt: string}|null The entry.
	 */
	private function scheduledEntry(mixed $spec): ?array {
		if (is_array($spec) === false || is_string($spec['firesAt'] ?? null) === false) {
			return null;
		}

		return [
			'from' => array_values(array_map('strval', (array)($spec['from'] ?? []))),
			'firesAt' => $spec['firesAt'],
		];
	}//end scheduledEntry()

	/**
	 * Bring the object's lifecycle timers in step with the object as written.
	 *
	 * @param LifecycleScheduleWrite $write The object, its lifecycle declaration, its schema's properties and the clock.
	 *
	 * @return array<string, string> What happened per transition: armed, rearmed, cancelled or kept.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function reconcile(LifecycleScheduleWrite $write): array {
		$done = [];
		foreach ($this->steps(write: $write) as $step) {
			$done[$step->name] = $this->step(step: $step);
		}

		return $done;
	}//end reconcile()

	/**
	 * Cancel every open lifecycle timer of a deleted object.
	 *
	 * @param ObjectEntity      $object The deleted object.
	 * @param DateTimeImmutable $now    The clock.
	 *
	 * @return array<string, string> `cancelled` per transition that had an open timer.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	public function cancelAll(ObjectEntity $object, DateTimeImmutable $now): array {
		$done = [];
		foreach ($this->timers()->open(uuid: (string)$object->getUuid()) as $name => $timer) {
			$step = new LifecycleScheduleStep(object: $object, name: $name, moment: null, timer: $timer, now: $now, reason: 'The object was deleted.');
			$done[$name] = $this->leave(step: $step);
		}

		return $done;
	}//end cancelAll()

	/**
	 * One step per scheduled transition, plus one cancelling each timer whose transition dropped its `firesAt`.
	 *
	 * @param LifecycleScheduleWrite $write The object, its lifecycle declaration, its schema's properties and the clock.
	 *
	 * @return array<int, LifecycleScheduleStep> The steps; none for a schema without `firesAt`.
	 */
	private function steps(LifecycleScheduleWrite $write): array {
		$scheduled = $this->scheduled(annotation: $write->annotation);
		if ($scheduled === []) {
			return [];
		}

		$open = $this->timers()->open(uuid: (string)$write->object->getUuid());
		$steps = [];
		foreach ($scheduled as $name => $spec) {
			$moment = $this->momentOf(write: $write, spec: $spec);
			$steps[] = new LifecycleScheduleStep(object: $write->object, name: $name, moment: $moment, timer: ($open[$name] ?? null), now: $write->now);
			unset($open[$name]);
		}

		return array_merge($steps, $this->leftoverSteps(write: $write, open: $open));
	}//end steps()

	/**
	 * A cancelling step for each open timer whose transition no longer declares `firesAt`.
	 *
	 * @param LifecycleScheduleWrite   $write The object and the clock.
	 * @param array<string, FlowTimer> $open  The open timers no scheduled transition claimed, by transition.
	 *
	 * @return array<int, LifecycleScheduleStep> The steps.
	 */
	private function leftoverSteps(LifecycleScheduleWrite $write, array $open): array {
		$steps = [];
		foreach ($open as $name => $timer) {
			$reason = 'The transition no longer declares firesAt.';
			$steps[] = new LifecycleScheduleStep(object: $write->object, name: $name, moment: null, timer: $timer, now: $write->now, reason: $reason);
		}

		return $steps;
	}//end leftoverSteps()

	/**
	 * When a scheduled transition should fire for the object, or null when it should not.
	 *
	 * @param LifecycleScheduleWrite                            $write The object and its schema.
	 * @param array{from: array<int, string>, firesAt: string} $spec  The transition's source states and date property.
	 *
	 * @return DateTimeImmutable|null The moment, or null outside the source states or without a date.
	 */
	private function momentOf(LifecycleScheduleWrite $write, array $spec): ?DateTimeImmutable {
		$data = $write->object->getObject();
		$state = ($data[(string)($write->annotation['field'] ?? '')] ?? null);
		if (in_array($state, $spec['from'], true) === false) {
			return null;
		}

		$format = ($write->properties[$spec['firesAt']]['format'] ?? null);
		return $this->moments()->of(value: ($data[$spec['firesAt']] ?? null), format: $format);
	}//end momentOf()

	/**
	 * One transition's step: arm, re-arm, cancel or keep.
	 *
	 * @param LifecycleScheduleStep $step The object, the transition, its moment, its timer and the clock.
	 *
	 * @return string What happened.
	 */
	private function step(LifecycleScheduleStep $step): string {
		if ($step->moment === null) {
			return $this->leave(step: $step);
		}

		if ($step->timer === null) {
			return $this->timers()->arm(step: $step, moment: $step->moment);
		}

		if ($step->timer->getFireAt()?->getTimestamp() === $step->moment->getTimestamp()) {
			return 'kept';
		}

		return $this->timers()->rearm(step: $step, moment: $step->moment);
	}//end step()

	/**
	 * A transition that should not fire: cancel its open timer, if it has one.
	 *
	 * @param LifecycleScheduleStep $step The step, its moment null.
	 *
	 * @return string `cancelled`, or `kept` when there was no timer.
	 */
	private function leave(LifecycleScheduleStep $step): string {
		if ($step->timer === null) {
			return 'kept';
		}

		$reason = ($step->reason ?? 'The object left the transition\'s source states or its date was cleared.');
		return $this->timers()->cancel(step: $step, reason: $reason);
	}//end leave()

	/**
	 * The timer commands, built once from the engine and the timer table.
	 *
	 * @return LifecycleScheduleTimers The commands.
	 */
	private function timers(): LifecycleScheduleTimers {
		if ($this->commands === null) {
			$this->commands = new LifecycleScheduleTimers(timers: $this->timers, store: $this->store);
		}

		return $this->commands;
	}//end timers()

	/**
	 * The date reader, in the instance's default time zone unless one was given.
	 *
	 * PHP's own default zone is UTC under Nextcloud, so a `date` would otherwise
	 * fire at UTC midnight instead of the start of the day where the instance is.
	 *
	 * @return LifecycleFireMoment The reader.
	 */
	private function moments(): LifecycleFireMoment {
		if ($this->moments === null) {
			$zone = (string)($this->config?->getSystemValueString('default_timezone', '') ?? '');
			$this->moments = new LifecycleFireMoment(zone: $zone);
		}

		return $this->moments;
	}//end moments()
}//end class
