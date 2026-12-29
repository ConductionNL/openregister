<?php

/**
 * Manifest calculations — the `x-openregister-calculations` of a profile schema, evaluated for `runtime.user`.
 *
 * Split out of {@see ManifestService} so the service keeps the profile lookup
 * and field allowlist, and this class keeps evaluating the calculations: which
 * results are injected (non-materialised ones only), how a failing expression is
 * logged and skipped, and how a result is serialised.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/openregister-app-manifest/spec.md#req-or-man-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ExpressionEvaluationFailureInterface;
use Psr\Log\LoggerInterface;

/**
 * Evaluates a profile schema's calculations for the manifest's `runtime.user` block.
 *
 * @spec openspec/specs/openregister-app-manifest/spec.md#req-or-man-013
 */
class ManifestCalculations {

	/**
	 * Constructor.
	 *
	 * @param ExpressionEvaluatorInterface $evaluator Expression evaluator, through the Kernel port.
	 * @param LoggerInterface              $logger    PSR logger.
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
	 * The string names of the materialised calculations.
	 *
	 * @param array<int|string, mixed> $calcs Calculation map for the schema.
	 *
	 * @return list<string> The names.
	 *
	 * @spec openspec/specs/openregister-app-manifest/spec.md#req-or-man-013
	 */
	public function materialisedNames(array $calcs): array {
		$names = [];
		foreach ($calcs as $name => $spec) {
			if (is_string($name) === true && is_array($spec) === true && ($spec['materialise'] ?? false) === true) {
				$names[] = $name;
			}
		}

		return $names;
	}//end materialisedNames()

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
