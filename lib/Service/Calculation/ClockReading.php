<?php

/**
 * OpenRegister ClockReading
 *
 * Tells whether a calculation expression reads the evaluation clock.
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
 * Whether an expression reads `now`: the `{"now": …}` operator anywhere in the
 * tree, or the literal `"now"` argument that `dateDiff`-style operators accept.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
 */
final class ClockReading {

	/**
	 * Whether the expression reads the evaluation clock.
	 *
	 * @param mixed $expression Expression AST (any node).
	 *
	 * @return bool True when `now` appears as an operator or as a literal argument.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function readsClock(mixed $expression): bool {
		if (is_string($expression) === true) {
			return $expression === 'now';
		}

		if (is_array($expression) === false) {
			return false;
		}

		return array_key_exists('now', $expression) === true || $this->anyReadsClock(values: $expression);
	}//end readsClock()

	/**
	 * Whether any child node reads the clock.
	 *
	 * @param array<mixed> $values The child nodes.
	 *
	 * @return bool True when one of them does.
	 */
	private function anyReadsClock(array $values): bool {
		foreach ($values as $value) {
			if ($this->readsClock(expression: $value) === true) {
				return true;
			}
		}

		return false;
	}//end anyReadsClock()
}//end class
