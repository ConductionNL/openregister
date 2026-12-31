<?php

/**
 * OpenRegister TemporalReadValues
 *
 * The current values of a schema's temporal calculations, for a render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TemporalValuesInterface;
use Psr\Log\LoggerInterface;

/**
 * Evaluates the temporal calculations that need only the object itself, whether they
 * are materialised or not, in declaration order, each seeing the values before it.
 * Only names the payload carries are returned, so a caller's field selection holds.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
 */
final class TemporalReadValues implements TemporalValuesInterface {

	/**
	 * Constructor.
	 *
	 * @param CalculationEvaluatorInterface $evaluator Classifies and evaluates the expressions.
	 * @param LoggerInterface               $logger    Logs a calculation that failed.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function __construct(
		private readonly CalculationEvaluatorInterface $evaluator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Today's value of every read-time temporal calculation the payload carries.
	 *
	 * @param array<int|string, mixed> $declared The schema's calculations by name.
	 * @param array<string, mixed>     $payload  The rendered data, with `@self`.
	 *
	 * @return array<string, mixed> The values by name.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	#[\Override]
	public function currentValues(array $declared, array $payload): array {
		$temporal = (new TemporalCalculationClassifier(evaluator: $this->evaluator))->readTimeCalculations(calculations: $declared);
		if ($temporal === []) {
			return [];
		}

		return array_intersect_key($this->inOrder(calculations: $temporal, payload: $payload), $payload);
	}//end currentValues()

	/**
	 * The value of each calculation in order; each sees the values before it, a failed one is left out.
	 *
	 * @param array<string, array<string, mixed>> $calculations The declarations by name.
	 * @param array<string, mixed>                $payload      The payload.
	 *
	 * @return array<string, mixed> The values by name.
	 */
	private function inOrder(array $calculations, array $payload): array {
		$values = [];
		foreach ($calculations as $name => $spec) {
			try {
				$values[$name]  = $this->value(expression: ($spec['expression'] ?? null), payload: $payload);
				$payload[$name] = $values[$name];
			} catch (\Throwable $e) {
				$this->logger->debug(sprintf('[RenderObject] Temporal calculation "%s" failed: %s', $name, $e->getMessage()));
			}
		}

		return $values;
	}//end inOrder()

	/**
	 * The value of one expression; a date comes back as ISO 8601.
	 *
	 * @param mixed                $expression The expression.
	 * @param array<string, mixed> $payload    The payload.
	 *
	 * @return mixed The value.
	 */
	private function value(mixed $expression, array $payload): mixed {
		$value = $this->evaluator->evaluate($payload, $expression);
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return $value;
	}//end value()
}//end class
