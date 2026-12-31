<?php

/**
 * OpenRegister TemporalCalculationClassifier
 *
 * Sorts a schema's declared calculations into stamps, temporal calculations
 * and plain ones.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * A stamp reads its own stored value (`coalesce(<itself>, now)`), so it is frozen once
 * set. A calculation is temporal when it reads the clock, or reads a temporal
 * calculation of the same schema, and is not a stamp. Everything else is plain.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
 */
final class TemporalCalculationClassifier {

	/**
	 * Constructor.
	 *
	 * @param CalculationEvaluatorInterface $evaluator Names the properties an expression reads.
	 */
	public function __construct(
		private readonly CalculationEvaluatorInterface $evaluator,
	) {
	}//end __construct()

	/**
	 * The temporal calculations that can be evaluated from the object alone, in declaration order.
	 *
	 * A temporal calculation that reads `@ref` or `@aggregate` is left out: resolving
	 * references for every read is the cost read-time evaluation avoids.
	 *
	 * @param array<string, mixed> $calculations The schema's `x-openregister-calculations`.
	 *
	 * @return array<string, array<string, mixed>> The calculations, keyed by name.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function readTimeCalculations(array $calculations): array {
		$temporal = $this->temporalNames(calculations: $calculations);
		$picked   = [];
		foreach ($calculations as $name => $spec) {
			if (in_array((string) $name, $temporal, true) === true && $this->readsReference(spec: $spec) === false) {
				$picked[(string) $name] = $spec;
			}
		}

		return $picked;
	}//end readTimeCalculations()

	/**
	 * The names of the temporal calculations, those that read another temporal one included.
	 *
	 * @param array<string, mixed> $calculations The schema's `x-openregister-calculations`.
	 *
	 * @return array<int, string> The names.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function temporalNames(array $calculations): array {
		$names = [];
		do {
			$known = $names;
			$names = $this->withReaders(calculations: $calculations, names: $names);
		} while ($names !== $known);

		return $names;
	}//end temporalNames()

	/**
	 * Whether a calculation is a stamp: its expression reads its own stored value.
	 *
	 * @param string $name The calculation's name.
	 * @param mixed  $spec The calculation's declaration.
	 *
	 * @return bool True for a stamp.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function isStamp(string $name, mixed $spec): bool {
		return in_array($name, $this->readNames(spec: $spec), true);
	}//end isStamp()

	/**
	 * The known names plus every calculation, not a stamp, that reads the clock or one of them.
	 *
	 * @param array<string, mixed> $calculations The declarations.
	 * @param array<int, string>   $names        The temporal names found so far.
	 *
	 * @return array<int, string> The names after one more pass.
	 */
	private function withReaders(array $calculations, array $names): array {
		foreach ($calculations as $name => $spec) {
			$name = (string) $name;
			if (in_array($name, $names, true) === true || $this->isStamp(name: $name, spec: $spec) === true) {
				continue;
			}

			if ($this->readsTime(spec: $spec, names: $names) === true) {
				$names[] = $name;
			}
		}

		return $names;
	}//end withReaders()

	/**
	 * Whether a declaration reads the clock or a calculation already known to be temporal.
	 *
	 * @param mixed              $spec  The calculation's declaration.
	 * @param array<int, string> $names The temporal names found so far.
	 *
	 * @return bool True when it does.
	 */
	private function readsTime(mixed $spec, array $names): bool {
		if (is_array($spec) === false) {
			return false;
		}

		return (new ClockReading())->readsClock(expression: ($spec['expression'] ?? null)) === true
			|| array_intersect($this->readNames(spec: $spec), $names) !== [];
	}//end readsTime()

	/**
	 * Whether a calculation reads a reference or an aggregate.
	 *
	 * @param mixed $spec The calculation's declaration.
	 *
	 * @return bool True when one of its properties starts with `@ref` or `@aggregate`.
	 */
	private function readsReference(mixed $spec): bool {
		foreach ($this->readNames(spec: $spec) as $read) {
			if (str_starts_with($read, '@ref') === true || str_starts_with($read, '@aggregate') === true) {
				return true;
			}
		}

		return false;
	}//end readsReference()

	/**
	 * The properties a declaration's expression reads.
	 *
	 * @param mixed $spec The calculation's declaration.
	 *
	 * @return array<int, string> The property names.
	 */
	private function readNames(mixed $spec): array {
		if (is_array($spec) === false) {
			return [];
		}

		return $this->evaluator->referencedProperties($spec['expression'] ?? null);
	}//end readNames()
}//end class
