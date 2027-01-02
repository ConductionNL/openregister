<?php

/**
 * Validates the reference blocks a calculation annotation can read.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

/**
 * Checks the shape of a schema's `x-openregister-references` and
 * `x-openregister-aggregate-refs` blocks, writing each problem into the walk.
 *
 * Each reference is a named object with a target schema and a mode:
 * `relatedObject` needs a field that is a schema property, `lookup` needs a
 * filters map. Each aggregate-reference is a named object with a target
 * schema and a metric; every metric but `count` needs a field.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class CalculationReferenceValidator {

	/**
	 * Allowed `metric` values for an aggregate-reference declaration.
	 */
	private const VALID_AGGREGATE_METRICS = ['count', 'sum', 'avg', 'min', 'max'];

	/**
	 * Validate both reference blocks of a schema.
	 *
	 * @param array<string, mixed> $schema Full schema.
	 * @param CalculationWalk      $walk   The validation state; problems are written into it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function validate(array $schema, CalculationWalk $walk): void {
		$this->validateReferences(references: ($schema['x-openregister-references'] ?? []), walk: $walk);
		$this->validateAggregateRefs(aggregateRefs: ($schema['x-openregister-aggregate-refs'] ?? []), walk: $walk);
	}//end validate()

	/**
	 * Whether a map entry is a named object.
	 *
	 * @param mixed $name The entry's key.
	 * @param mixed $spec The entry's value.
	 *
	 * @return bool
	 */
	private function isNamedSpec(mixed $name, mixed $spec): bool {
		return is_string($name) === true && $name !== '' && is_array($spec) === true;
	}//end isNamedSpec()

	/**
	 * Validate the `x-openregister-references` block.
	 *
	 * @param mixed           $references The references block.
	 * @param CalculationWalk $walk       The validation state.
	 *
	 * @return void
	 */
	private function validateReferences(mixed $references, CalculationWalk $walk): void {
		if (is_array($references) === false) {
			return;
		}

		foreach ($references as $refName => $refSpec) {
			if ($this->isNamedSpec(name: $refName, spec: $refSpec) === false) {
				$walk->fail(code: 'reference-malformed', message: sprintf('Reference "%s" must be a named object.', (string)$refName));
				continue;
			}

			$walk->name = $refName;
			$this->validateReference(spec: $refSpec, walk: $walk);
		}
	}//end validateReferences()

	/**
	 * Validate one reference: target schema, mode and the mode's own key.
	 *
	 * @param array<string, mixed> $spec The reference spec.
	 * @param CalculationWalk      $walk The validation state, named after the reference.
	 *
	 * @return void
	 */
	private function validateReference(array $spec, CalculationWalk $walk): void {
		if ((string)($spec['schema'] ?? '') === '') {
			$walk->fail(code: 'reference-no-schema', message: sprintf('Reference "%s" requires a target schema.', $walk->name));
		}

		$this->checkReferenceMode(spec: $spec, walk: $walk);
	}//end validateReference()

	/**
	 * Check a reference's mode and the mode's own key.
	 *
	 * @param array<string, mixed> $spec The reference spec.
	 * @param CalculationWalk      $walk The validation state, named after the reference.
	 *
	 * @return void
	 */
	private function checkReferenceMode(array $spec, CalculationWalk $walk): void {
		$mode = (string)($spec['mode'] ?? '');
		if ($mode === 'relatedObject') {
			$this->checkReferenceField(field: (string)($spec['field'] ?? ''), walk: $walk);
			return;
		}

		if ($mode !== 'lookup') {
			$walk->fail(code: 'reference-bad-mode', message: sprintf('Reference "%s" mode must be relatedObject or lookup.', $walk->name));
			return;
		}

		if (is_array($spec['filters'] ?? null) === false) {
			$walk->fail(code: 'reference-no-filters', message: sprintf('Reference "%s" (lookup) requires a filters map.', $walk->name));
		}
	}//end checkReferenceMode()

	/**
	 * Check the field of a relatedObject reference: present and a schema property.
	 *
	 * @param string          $field The field.
	 * @param CalculationWalk $walk  The validation state.
	 *
	 * @return void
	 */
	private function checkReferenceField(string $field, CalculationWalk $walk): void {
		if ($field === '') {
			$walk->fail(code: 'reference-no-field', message: sprintf('Reference "%s" (relatedObject) requires a field.', $walk->name));
			return;
		}

		if (in_array($field, $walk->propKeys, true) === false) {
			$walk->fail(
				code: 'reference-field-unknown',
				message: sprintf('Reference "%s": field "%s" is not a schema property.', $walk->name, $field)
			);
		}
	}//end checkReferenceField()

	/**
	 * Validate the `x-openregister-aggregate-refs` block.
	 *
	 * @param mixed           $aggregateRefs The aggregate-references block.
	 * @param CalculationWalk $walk          The validation state.
	 *
	 * @return void
	 */
	private function validateAggregateRefs(mixed $aggregateRefs, CalculationWalk $walk): void {
		if (is_array($aggregateRefs) === false) {
			return;
		}

		foreach ($aggregateRefs as $aggName => $aggSpec) {
			if ($this->isNamedSpec(name: $aggName, spec: $aggSpec) === false) {
				$message = sprintf('Aggregate-reference "%s" must be a named object.', (string)$aggName);
				$walk->fail(code: 'aggregate-ref-malformed', message: $message);
				continue;
			}

			$walk->name = $aggName;
			$this->validateAggregateRef(spec: $aggSpec, walk: $walk);
		}
	}//end validateAggregateRefs()

	/**
	 * Validate one aggregate-reference: target schema, metric and its field.
	 *
	 * @param array<string, mixed> $spec The aggregate-reference spec.
	 * @param CalculationWalk      $walk The validation state, named after the reference.
	 *
	 * @return void
	 */
	private function validateAggregateRef(array $spec, CalculationWalk $walk): void {
		if ((string)($spec['schema'] ?? '') === '') {
			$walk->fail(code: 'aggregate-ref-no-schema', message: sprintf('Aggregate-reference "%s" requires a target schema.', $walk->name));
		}

		$metric = (string)($spec['metric'] ?? '');
		if (in_array($metric, self::VALID_AGGREGATE_METRICS, true) === false) {
			$allowed = implode(', ', self::VALID_AGGREGATE_METRICS);
			$walk->fail(code: 'aggregate-ref-bad-metric', message: sprintf('Aggregate-reference "%s" metric must be one of [%s].', $walk->name, $allowed));
			return;
		}

		if ($metric !== 'count' && (string)($spec['field'] ?? '') === '') {
			$walk->fail(code: 'aggregate-ref-no-field', message: sprintf('Aggregate-reference "%s" metric "%s" requires a field.', $walk->name, $metric));
		}
	}//end validateAggregateRef()
}//end class
