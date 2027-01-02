<?php

/**
 * A calculation's value on one object, read at instants from a starting point.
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
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationClock;
use OCA\OpenRegister\Service\Calculation\EvaluationException;

/**
 * One calculation on one object's payload, evaluated on a moved clock (design D-4). The search reads it from
 * `from` onwards; the evaluator is copied onto each instant, never changed.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
final class ValueOverTime {

	/**
	 * Constructor.
	 *
	 * @param CalculationEvaluator $evaluator  The evaluator.
	 * @param array<string, mixed> $payload    The object's calculation payload.
	 * @param mixed                $expression The calculation's expression.
	 * @param DateTimeImmutable    $from       The instant the search starts at, normally the save.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly CalculationEvaluator $evaluator,
		private readonly array $payload,
		private readonly mixed $expression,
		public readonly DateTimeImmutable $from,
	) {
	}//end __construct()

	/**
	 * The value at an instant, or null when it cannot be evaluated there.
	 *
	 * @param DateTimeImmutable $instant The instant.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function at(DateTimeImmutable $instant): mixed {
		try {
			return $this->evaluator->atClock(clock: new EvaluationClock(fixed: $instant))
				->evaluate(object: $this->payload, expression: $this->expression);
		} catch (EvaluationException) {
			return null;
		}
	}//end at()
}//end class
