<?php

/**
 * Arms the moments of an object's step temporal calculations after its save.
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
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\CalculationMomentMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;

/**
 * Arming of design D-4: after a save, each `calculatedChange` rule on another temporal calculation gets a
 * moment at its next crossing, and each materialised step calculation that reads the clock gets one moment,
 * at the first second its value differs from its value now. An object in a terminal lifecycle state arms nothing
 * and loses the moments it had.
 *
 * A step calculation is one whose property is a boolean or a string with an enum: its value changes a few times
 * in an object's life, so a timer is cheap. Continuous values (counts of days, amounts) are left to read time.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class MomentArming {

	/**
	 * Constructor.
	 *
	 * @param CalculationMomentMapper $moments   The moments, stored as FlowTimer moment rows.
	 * @param NextChangeSearch        $search    The next-change search.
	 * @param CalculationEvaluator    $evaluator The evaluator, moved to other instants by the search.
	 * @param TemporalCalculations    $temporal  Which calculations read the clock.
	 * @param LifecycleTerminals      $terminals The schema's terminal lifecycle states.
	 * @param RuleCrossings           $rules     The `calculatedChange` rules that need a moment of their own.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly CalculationMomentMapper $moments,
		private readonly NextChangeSearch $search,
		private readonly CalculationEvaluator $evaluator,
		private readonly TemporalCalculations $temporal,
		private readonly LifecycleTerminals $terminals,
		private readonly RuleCrossings $rules,
	) {
	}//end __construct()

	/**
	 * Arm, or clear, the moments of one saved object.
	 *
	 * @param SavedObject $saved The object, its schema, the payload of the save and when it was saved.
	 *
	 * @return int The moments armed.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function arm(SavedObject $saved): int {
		if ($this->armsNothing(saved: $saved) === true) {
			return 0;
		}

		$steps = $this->stepCalculations(schema: $saved->schema);

		return $this->armSteps(saved: $saved, steps: $steps) + $this->armRules(saved: $saved, steps: array_keys($steps));
	}//end arm()

	/**
	 * Whether the object arms nothing: it has no uuid yet, or it is in a terminal state, which clears its moments.
	 *
	 * @param SavedObject $saved The saved object.
	 *
	 * @return bool True when nothing is armed.
	 */
	private function armsNothing(SavedObject $saved): bool {
		$uuid = (string) $saved->object->getUuid();
		if ($uuid === '') {
			return true;
		}

		$terminals = $this->terminals->of(schema: $saved->schema);
		if ($this->terminals->isTerminal(terminals: $terminals, data: $saved->object->getObject()) === false) {
			return false;
		}

		$this->moments->deleteForObject(objectUuid: $uuid);
		return true;
	}//end armsNothing()

	/**
	 * Arm each step calculation at its next change.
	 *
	 * @param SavedObject          $saved The saved object.
	 * @param array<string, mixed> $steps Expression by step calculation name.
	 *
	 * @return int The moments armed.
	 */
	private function armSteps(SavedObject $saved, array $steps): int {
		foreach ($steps as $name => $expression) {
			$next   = $this->search->forValue(value: $this->valueOf(saved: $saved, expression: $expression));
			$moment = (new CalculationMoment())->about(object: $saved->object, subject: CalculationMoment::CALCULATION . $name);
			$this->moments->arm(moment: $moment->at(dueAt: $next->at));
		}

		return count($steps);
	}//end armSteps()

	/**
	 * Arm each `calculatedChange` rule that needs a moment of its own at its next crossing.
	 *
	 * @param SavedObject  $saved The saved object.
	 * @param list<string> $steps The step calculations, which have moments of their own.
	 *
	 * @return int The moments armed.
	 */
	private function armRules(SavedObject $saved, array $steps): int {
		$crossings = $this->rules->of(schema: $saved->schema, steps: $steps);
		foreach ($crossings as $key => $crossing) {
			$next = $this->rules->next(trigger: $crossing['trigger'], value: $this->valueOf(saved: $saved, expression: $crossing['expression']));
			$moment = (new CalculationMoment())->about(object: $saved->object, subject: CalculationMoment::RULE . $key);
			$this->moments->arm(moment: $moment->at(dueAt: $next->at));
		}

		return count($crossings);
	}//end armRules()

	/**
	 * A calculation on the saved object, searched from the save.
	 *
	 * @param SavedObject $saved      The saved object.
	 * @param mixed       $expression The calculation's expression.
	 *
	 * @return ValueOverTime The value.
	 */
	private function valueOf(SavedObject $saved, mixed $expression): ValueOverTime {
		return new ValueOverTime(evaluator: $this->evaluator, payload: $saved->payload, expression: $expression, from: $saved->savedAt);
	}//end valueOf()

	/**
	 * The schema's materialised calculations that read the clock and have a step-shaped property.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed> Expression by calculation name.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function stepCalculations(Schema $schema): array {
		$properties = $schema->getProperties();
		$steps      = [];
		foreach ($this->temporal->materialised(schema: $schema) as $name => $spec) {
			if ($this->temporal->anyTemporal(calculations: [(string) $name => $spec]) === false) {
				continue;
			}

			if ($this->isStep(property: ($properties[$name] ?? null)) === true) {
				$steps[$name] = ($spec['expression'] ?? null);
			}
		}

		return $steps;
	}//end stepCalculations()

	/**
	 * Whether a property's declared type is step-shaped: a boolean, or a string with an enum.
	 *
	 * @param mixed $property The property declaration.
	 *
	 * @return bool True for a step.
	 */
	private function isStep(mixed $property): bool {
		if (is_array($property) === false) {
			return false;
		}

		$type = ($property['type'] ?? null);
		if ($type === 'boolean') {
			return true;
		}

		return $type === 'string' && is_array($property['enum'] ?? null) === true;
	}//end isStep()
}//end class
