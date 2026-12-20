<?php

/**
 * OpenRegister Condition Value Checks
 *
 * The value comparisons a local `visibleWhen` condition's operators make:
 * loose equality, emptiness, and list membership.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * Compares the value a condition reads with the value it names, the way the client does.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class ConditionValueChecks {
	/**
	 * Loose primitive equality: both sides normalised to a string, null to ''.
	 *
	 * @param mixed $left  One side.
	 * @param mixed $right The other side.
	 *
	 * @return bool Whether they are equal.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function same(mixed $left, mixed $right): bool {
		if (is_array($left) === true || is_array($right) === true) {
			return $left === $right;
		}

		return $this->normalise(value: $left) === $this->normalise(value: $right);
	}//end same()


	/**
	 * A primitive as the comparison string.
	 *
	 * @param mixed $value The primitive.
	 *
	 * @return string Its comparison form.
	 */
	private function normalise(mixed $value): string {
		if ($value === null) {
			return '';
		}

		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end normalise()


	/**
	 * Whether a value is empty: null, '' or an empty list, as the client treats them alike.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool Whether it is empty.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function isEmpty(mixed $value): bool {
		if ($value === null || $value === []) {
			return true;
		}

		return $value === '';
	}//end isEmpty()


	/**
	 * Whether the value is one of the listed values.
	 *
	 * @param mixed $actual   The value read.
	 * @param mixed $expected The list.
	 *
	 * @return bool Whether it is listed.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function inList(mixed $actual, mixed $expected): bool {
		if (is_array($expected) === false) {
			return false;
		}

		foreach ($expected as $candidate) {
			if ($this->same(left: $actual, right: $candidate) === true) {
				return true;
			}
		}

		return false;
	}//end inList()


	/**
	 * Whether the value, or any entry of a list value, is one of the listed values.
	 *
	 * @param mixed $actual   The value read.
	 * @param mixed $expected The list.
	 *
	 * @return bool Whether one is listed.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function anyOf(mixed $actual, mixed $expected): bool {
		$candidates = [$actual];
		if (is_array($actual) === true) {
			$candidates = $actual;
		}
		foreach ($candidates as $candidate) {
			if ($this->inList(actual: $candidate, expected: $expected) === true) {
				return true;
			}
		}

		return false;
	}//end anyOf()


	/**
	 * Whether a list value holds the sought value; a non-list never does.
	 *
	 * @param mixed $actual   The value read.
	 * @param mixed $expected The sought value.
	 *
	 * @return bool Whether it is contained.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function contains(mixed $actual, mixed $expected): bool {
		if (is_array($actual) === false) {
			return false;
		}

		return $this->inList(actual: $expected, expected: $actual);
	}//end contains()

}//end class
