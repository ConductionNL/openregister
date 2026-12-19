<?php

/**
 * Constraint Set Matcher.
 *
 * Matches a tool call's arguments against one argument-scoped grant's
 * constraint set, for ToolGrantResolver::violationFor().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-pinned-argument-that-differs-is-refused-before-dispatch
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Capability;

/**
 * The first constraint of one constraint set that a call's arguments do not satisfy.
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-pinned-argument-that-differs-is-refused-before-dispatch
 */
final class ConstraintSetMatcher {

	/**
	 * The first constraint in ONE set that `$arguments` does not satisfy.
	 *
	 * An argument the set does not mention is left to the tool's own validation. An
	 * argument the set DOES mention but the call omits is a violation, not a pass:
	 * a pin that can be skipped by leaving the argument out is not a pin.
	 *
	 * @param array<string, array{mode:string, values:array<int,string>}> $set One constraint set.
	 * @param array<string, mixed> $arguments The call's arguments.
	 *
	 * @return array{argument:string, mode:string, values:array<int,string>}|null
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-pinned-argument-that-differs-is-refused-before-dispatch
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-a-value-outside-a-closed-set-is-refused
	 */
	public function violation(array $set, array $arguments): ?array {
		foreach ($set as $argument => $constraint) {
			if (array_key_exists($argument, $arguments) === false
				|| $this->valueConforms(value: $arguments[$argument], values: $constraint['values']) === false
			) {
				return ['argument' => $argument, 'mode' => $constraint['mode'], 'values' => $constraint['values']];
			}
		}

		return null;
	}//end violation()

	/**
	 * Whether one present argument value is among a constraint's permitted values.
	 *
	 * @param mixed              $value  The argument value.
	 * @param array<int, string> $values The permitted values.
	 *
	 * @return bool
	 */
	private function valueConforms(mixed $value, array $values): bool {
		if (is_scalar($value) === false && $value !== null) {
			// A structured value cannot satisfy a scalar constraint — fail closed
			// rather than stringify it into an accidental match.
			return false;
		}

		return in_array($this->scalarToString(value: $value), $values, true);
	}//end valueConforms()

	/**
	 * Render a scalar argument value as the string a constraint compares against.
	 *
	 * Booleans become `true`/`false` rather than `1`/``, so a grant can pin a
	 * boolean argument readably and an unset-looking empty string can never
	 * accidentally satisfy a `false` pin.
	 *
	 * @param mixed $value The scalar (or null) argument value.
	 *
	 * @return string
	 */
	private function scalarToString(mixed $value): string {
		if (is_bool($value) === true) {
			if ($value === true) {
				return 'true';
			}

			return 'false';
		}

		if ($value === null) {
			return '';
		}

		return (string)$value;
	}//end scalarToString()
}//end class
