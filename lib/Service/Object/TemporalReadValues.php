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
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\TemporalCalculationClassifier;

/**
 * Evaluates the temporal calculations that need only the object itself, whether
 * they are materialised or not, so a read never returns a value the clock has
 * moved past. Only names the rendered data carries are returned, so a caller's
 * field selection is respected.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
 */
final class TemporalReadValues {

	/**
	 * Constructor.
	 *
	 * @param CalculationEvaluatorInterface $evaluator    Classifies and evaluates the expressions.
	 * @param VirtualCalculations           $calculations Evaluates a list of declarations in order.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function __construct(
		private readonly CalculationEvaluatorInterface $evaluator,
		private readonly VirtualCalculations $calculations,
	) {
	}//end __construct()

	/**
	 * The current value of every read-time temporal calculation the data carries.
	 *
	 * @param array<int|string, mixed> $declared The schema's calculations by name.
	 * @param array<string, mixed>     $payload  The rendered data, with `@self`.
	 *
	 * @return array<string, mixed> The values by name.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function over(array $declared, array $payload): array {
		$temporal = (new TemporalCalculationClassifier(evaluator: $this->evaluator))->readTimeCalculations(calculations: $declared);
		if ($temporal === []) {
			return [];
		}

		return array_intersect_key($this->calculations->inOrder(calculations: $temporal, payload: $payload), $payload);
	}//end over()
}//end class
