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

use DateTimeImmutable;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\CalculationMomentMapper;
use OCA\OpenRegister\Db\ObjectEntity;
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
	 * @param CalculationMomentMapper $moments    The moments table.
	 * @param NextChangeSearch        $search     The next-change search.
	 * @param CalculationEvaluator    $evaluator  The evaluator, moved to other instants by the search.
	 * @param TemporalCalculations    $temporal   Which calculations read the clock.
	 * @param LifecycleTerminals      $terminals  The schema's terminal lifecycle states.
	 * @param RuleCrossings           $rules      The `calculatedChange` rules that need a moment of their own.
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
	 * @param ObjectEntity           $object  The object as it is being saved.
	 * @param Schema                 $schema  Its schema.
	 * @param array<string, mixed>   $payload The calculation payload of the save (data plus @self and @ref).
	 * @param DateTimeImmutable|null $now     The clock; the real time when null.
	 *
	 * @return int The moments armed.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function arm(ObjectEntity $object, Schema $schema, array $payload, ?DateTimeImmutable $now = null): int {
		$uuid = (string) $object->getUuid();
		if ($uuid === '') {
			return 0;
		}

		if ($this->terminals->isTerminal(terminals: $this->terminals->of(schema: $schema), data: $object->getObject()) === true) {
			$this->moments->deleteForObject(objectUuid: $uuid);
			return 0;
		}

		$now   = ($now ?? new DateTimeImmutable('now'));
		$armed = 0;
		foreach ($this->stepCalculations(schema: $schema) as $name => $expression) {
			$next = $this->search->forExpression(evaluator: $this->evaluator, object: $payload, expression: $expression, from: $now);
			$this->moments->arm(object: $object, subject: CalculationMoment::CALCULATION . $name, dueAt: $next->at, now: $now);
			$armed++;
		}

		foreach ($this->rules->of(schema: $schema, steps: array_keys($this->stepCalculations(schema: $schema))) as $key => $crossing) {
			$next = $this->rules->next(crossing: $crossing, payload: $payload, from: $now);
			$this->moments->arm(object: $object, subject: CalculationMoment::RULE . $key, dueAt: $next->at, now: $now);
			$armed++;
		}

		return $armed;
	}//end arm()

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
