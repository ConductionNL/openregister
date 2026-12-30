<?php

/**
 * Finds the next crossing of a `calculatedChange` rule on a temporal calculation.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationClock;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;

/**
 * The rule side of design D-4: which `calculatedChange` rules watch a temporal calculation, and the next
 * instant each one's crossing holds, decided the way NotificationTriggerMatcher decides it at dispatch.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */
class RuleCrossings {

	/**
	 * Constructor.
	 *
	 * @param NextChangeSearch     $search    The next-change search.
	 * @param CalculationEvaluator $evaluator The evaluator, moved to other instants.
	 * @param TemporalCalculations $temporal  Which calculations read the clock.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		private readonly NextChangeSearch $search,
		private readonly CalculationEvaluator $evaluator,
		private readonly TemporalCalculations $temporal,
	) {
	}//end __construct()

	/**
	 * The schema's `calculatedChange` rules on a temporal calculation that no step moment already covers.
	 *
	 * A rule on a materialised step calculation fires from that calculation's own moment, whose re-save
	 * raises the update event; every other temporal field gets a moment of its own.
	 *
	 * @param Schema       $schema The schema.
	 * @param list<string> $steps  The materialised step calculations, which have moments of their own.
	 *
	 * @return array<string, array{trigger: array<string, mixed>, expression: mixed}> The crossing by rule key.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function of(Schema $schema, array $steps): array {
		$calculations = $this->declared(schema: $schema, key: 'x-openregister-calculations');
		$crossings    = [];
		foreach ($this->declared(schema: $schema, key: 'x-openregister-notifications') as $key => $rule) {
			$trigger = null;
			if (is_array($rule) === true) {
				$trigger = ($rule['trigger'] ?? null);
			}

			if (is_array($trigger) === false || ($trigger['type'] ?? null) !== 'calculatedChange' || ($rule['enabled'] ?? true) === false) {
				continue;
			}

			$field = (string) ($trigger['field'] ?? '');
			$spec  = ($calculations[$field] ?? null);
			if (is_array($spec) === false || in_array($field, $steps, true) === true
				|| $this->temporal->anyTemporal(calculations: [$field => $spec]) === false
			) {
				continue;
			}

			$crossings[(string) $key] = ['trigger' => $trigger, 'expression' => ($spec['expression'] ?? null)];
		}

		return $crossings;
	}//end ruleCrossings()

	/**
	 * The next instant the rule's crossing holds, or the horizon.
	 *
	 * A crossing holds for one second only (the value then meets `condition`, the value a second before meets
	 * `previously`), so the search follows the truth of each side, which holds for spans, and checks the crossing
	 * at each instant one of them flips, the way NotificationTriggerMatcher decides it at dispatch.
	 *
	 * @param array{trigger: array<string, mixed>, expression: mixed} $crossing The rule's trigger and field expression.
	 * @param array<string, mixed>                                     $payload  The calculation payload.
	 * @param DateTimeImmutable                                        $from     The instant to search from.
	 *
	 * @return NextChange When to arm.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function next(array $crossing, array $payload, DateTimeImmutable $from): NextChange {
		$trigger = $crossing['trigger'];
		$sides   = function (DateTimeImmutable $instant) use ($crossing, $payload, $trigger): array {
			$value = $this->valueAt(expression: $crossing['expression'], payload: $payload, instant: $instant);
			return [
				$this->sideHolds(trigger: $trigger, operators: ($trigger['condition'] ?? null), value: $value),
				$this->sideHolds(trigger: $trigger, operators: ($trigger['previously'] ?? null), value: $value),
			];
		};

		$horizon = $from->modify('+' . NextChangeSearch::HORIZON_DAYS . ' days');
		$next    = $this->search->find(valueAt: $sides, from: $from);
		while ($next->horizon === false && $next->at < $horizon) {
			if ($sides($next->at)[0] === true && $sides($next->at->modify('-1 second'))[1] === true) {
				return $next;
			}

			$next = $this->search->find(valueAt: $sides, from: $next->at);
		}

		return new NextChange(at: $horizon, horizon: true);
	}//end nextCrossing()

	/**
	 * Whether a value meets one side of a crossing, as NotificationTriggerMatcher reads it; an undeclared side holds.
	 *
	 * @param array<string, mixed> $trigger   The rule's trigger.
	 * @param mixed                $operators The side's operators.
	 * @param mixed                $value     The field value.
	 *
	 * @return bool True when the side holds.
	 */
	private function sideHolds(array $trigger, mixed $operators, mixed $value): bool {
		$field = (string) $trigger['field'];
		$side  = ['type' => 'calculatedChange', 'field' => $field, 'condition' => $operators];
		$data  = [$field => $value];

		return (new NotificationTriggerMatcher(trigger: 'calculatedChange', context: ['_newData' => $data, '_oldData' => $data]))
			->matches(triggerSpec: $side);
	}//end sideHolds()

	/**
	 * A calculation's value at an instant, or null when it cannot be evaluated there.
	 *
	 * @param mixed                $expression The expression.
	 * @param array<string, mixed> $payload    The calculation payload.
	 * @param DateTimeImmutable    $instant    The instant.
	 *
	 * @return mixed The value.
	 */
	private function valueAt(mixed $expression, array $payload, DateTimeImmutable $instant): mixed {
		try {
			return $this->evaluator->atClock(clock: new EvaluationClock(fixed: $instant))->evaluate(object: $payload, expression: $expression);
		} catch (EvaluationException) {
			return null;
		}
	}//end valueAt()

	/**
	 * One annotation block of the schema's configuration, as a map, or empty.
	 *
	 * @param Schema $schema The schema.
	 * @param string $key    The annotation key.
	 *
	 * @return array<int|string, mixed> The block.
	 */
	private function declared(Schema $schema, string $key): array {
		$block = (($schema->getConfiguration() ?? [])[$key] ?? null);
		if (is_array($block) === false) {
			return [];
		}

		return $block;
	}//end declared()

}//end class
