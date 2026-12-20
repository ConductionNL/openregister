<?php

/**
 * QualityAuditDefinition - the faults of a quality audit's definition
 *
 * Split out of QualityAuditEvaluator: whether an audit names a population, a
 * rule set the scorer knows and a tolerance, before it is saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

/**
 * Lists what stops a quality audit definition from being saved.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
 */
final class QualityAuditDefinition {
	/**
	 * The faults of an audit definition.
	 *
	 * @param array<string, mixed> $audit The audit definition.
	 *
	 * @return array<int, string> The faults; empty when the audit can be saved.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function faults(array $audit): array {
		$faults = [];
		if (trim((string)($audit['name'] ?? '')) === '') {
			$faults[] = 'name: an audit needs a name.';
		}

		$faults = array_merge($faults, $this->populationFaults(population: ($audit['population'] ?? null)));
		$faults = array_merge($faults, $this->ruleFaults(rules: ($audit['rules'] ?? null)));
		return array_merge($faults, $this->toleranceFaults(tolerance: ($audit['tolerance'] ?? null)));
	}//end faults()

	/**
	 * The fault of a tolerance that is not a number from 0 to 1.
	 *
	 * @param mixed $tolerance The declared tolerance.
	 *
	 * @return array<int, string> The faults.
	 */
	private function toleranceFaults(mixed $tolerance): array {
		if ((is_int($tolerance) === false && is_float($tolerance) === false) || $tolerance < 0 || $tolerance > 1) {
			return ['tolerance: a number from 0 to 1.'];
		}

		return [];
	}//end toleranceFaults()

	/**
	 * The faults of a population.
	 *
	 * @param mixed $population The declared population.
	 *
	 * @return array<int, string> The faults.
	 */
	private function populationFaults(mixed $population): array {
		if (is_array($population) === false) {
			return ['population: an audit needs a population naming a register and a schema.'];
		}

		$faults = $this->populationNameFaults(population: $population);
		$filters = ($population['filters'] ?? []);
		if (is_array($filters) === false || ($filters !== [] && array_is_list($filters) === true)) {
			$faults[] = 'population.filters: an object of field and value.';
		}

		return $faults;
	}//end populationFaults()

	/**
	 * The faults of a rule set.
	 *
	 * @param mixed $rules The declared rules.
	 *
	 * @return array<int, string> The faults.
	 */
	private function ruleFaults(mixed $rules): array {
		if (is_array($rules) === false || $rules === []) {
			return ['rules: an audit needs at least one rule.'];
		}

		$faults = [];
		foreach (array_values($rules) as $index => $rule) {
			$fault = $this->ruleFault(index: $index, rule: $rule);
			if ($fault !== null) {
				$faults[] = $fault;
			}
		}

		return $faults;
	}//end ruleFaults()

	/**
	 * The fault of one rule: a type the scorer does not know, else a missing field.
	 *
	 * @param int   $index The rule's position.
	 * @param mixed $rule  The declared rule.
	 *
	 * @return string|null The fault; null when the rule is sound.
	 */
	private function ruleFault(int $index, mixed $rule): ?string {
		if (is_array($rule) === false || in_array(($rule['type'] ?? null), QualityAuditEvaluator::RULE_TYPES, true) === false) {
			return sprintf('rules[%d]: the type is one of %s.', $index, implode(', ', QualityAuditEvaluator::RULE_TYPES));
		}

		if (trim((string)($rule['field'] ?? '')) === '') {
			return sprintf('rules[%d]: the rule names no field.', $index);
		}

		return null;
	}//end ruleFault()

	/**
	 * The faults of the register and the schema a population names.
	 *
	 * @param array<string, mixed> $population The declared population.
	 *
	 * @return array<int, string> The faults.
	 */
	private function populationNameFaults(array $population): array {
		$faults = [];
		foreach (['register', 'schema'] as $key) {
			$value = ($population[$key] ?? null);
			if ((is_string($value) === false || trim($value) === '') && is_int($value) === false) {
				$faults[] = sprintf('population.%s: the population names no %s.', $key, $key);
			}
		}

		return $faults;
	}//end populationNameFaults()
}//end class
