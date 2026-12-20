<?php

/**
 * ManifestCalculations - the read-time calculations of a manifest's runtime.user
 *
 * Split out of ManifestService: evaluates a profile schema's
 * `x-openregister-calculations` against the profile data and merges the
 * non-materialised results into the user context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ExpressionEvaluationFailureInterface;
use Psr\Log\LoggerInterface;

/**
 * Evaluates a manifest profile's calculations.
 *
 * @spec openspec/specs/openregister-app-manifest/spec.md#req-or-man-013
 */
final class ManifestCalculations {
	/**
	 * Constructor.
	 *
	 * @param ExpressionEvaluatorInterface $evaluator Evaluates one calculation expression.
	 * @param LoggerInterface              $logger    Logs a failing calculation.
	 */
	public function __construct(
		private readonly ExpressionEvaluatorInterface $evaluator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Evaluate the calculations from the schema and merge the non-materialised
	 * results into $context.
	 *
	 * @param CalculationRun       $run     The user, evaluation data including `@self`, and calculation spec map.
	 * @param array<string, mixed> $context Base context (already contains filtered profile fields).
	 *
	 * @return array<string, mixed> Enriched context.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#req-or-man-013
	 */
	public function apply(CalculationRun $run, array $context): array {
		foreach ($run->calcs as $name => $spec) {
			if (is_array($spec) === false) {
				continue;
			}

			$outcome = $this->evaluateCalculation(run: $run, name: (string) $name);
			// Only inject non-materialised computations here; materialised ones
			// are already stored in the profile payload and surfaced via $context.
			if ($outcome['ok'] === true && ($spec['materialise'] ?? false) !== true) {
				$context[(string) $name] = $this->serialise(value: $outcome['value']);
			}
		}

		return $context;
	}//end apply()

	/**
	 * Evaluate one calculation; a failing expression is logged and reported as not ok.
	 *
	 * @param CalculationRun $run  The user, evaluation data and calculation spec map.
	 * @param string         $name The calculation name.
	 *
	 * @return array{ok: bool, value: mixed} Whether it evaluated, and its raw value.
	 */
	private function evaluateCalculation(CalculationRun $run, string $name): array {
		try {
			return ['ok' => true, 'value' => $this->evaluator->evaluate($run->data, ($run->calcs[$name]['expression'] ?? null))];
		} catch (ExpressionEvaluationFailureInterface $e) {
			$this->logger->warning(
				message: sprintf('[ManifestService] Calculation "%s" failed for user "%s": %s', $name, $run->userId, $e->getMessage()),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return ['ok' => false, 'value' => null];
		}
	}//end evaluateCalculation()

	/**
	 * Serialise a calculation result into a JSON-friendly value.
	 *
	 * @param mixed $value Raw evaluator output.
	 *
	 * @return mixed JSON-safe representation.
	 */
	private function serialise(mixed $value): mixed {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return $value;
	}//end serialise()
}//end class
