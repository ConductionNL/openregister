<?php

/**
 * Checks that the operand of a scheduled-trigger filter operator suits that operator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateInterval;
use Exception;

/**
 * The operand rules of the filter grammar: a membership operator wants a non-empty list,
 * a duration operator an ISO-8601 duration, an instant operator `now`, a date or a signed
 * duration, and every other operator a scalar. ScheduledFilterParser asks it once per
 * operator object, so the accept decision and the error that explains a rejection still
 * come from the same grammar tables.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess)
 */
final class ScheduledFilterOperands {

	/**
	 * Check that an operand suits its operator.
	 *
	 * @param array<string, mixed>    $spec     The operator object, with a known operator and its operand key.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function validate(array $spec, ScheduledFilterPosition $position): array {
		$operator = (string) $spec['operator'];

		if (in_array($operator, ScheduledFilterGrammar::MEMBERSHIP_OPERATORS, true) === true) {
			return $this->validateMembershipOperand(spec: $spec, position: $position);
		}

		if (in_array($operator, ScheduledFilterGrammar::DURATION_OPERATORS, true) === true) {
			return $this->validateDurationOperand(spec: $spec, position: $position);
		}

		if (in_array($operator, ScheduledFilterGrammar::INSTANT_OPERATORS, true) === true) {
			return $this->validateInstantOperand(spec: $spec, position: $position);
		}

		return $this->validateScalarOperand(spec: $spec, position: $position);

	}//end validate()

	/**
	 * Check a membership operand is a non-empty list.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateMembershipOperand(array $spec, ScheduledFilterPosition $position): array {
		$operand = $spec['values'];
		if (is_array($operand) === true && array_is_list($operand) === true && $operand !== []) {
			return [];
		}

		$diagnosis = ' uses operator "%s" and therefore requires "values" to be a non-empty list.';
		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-values',
				finding: ['suffix' => '.values', 'value' => $operand, 'diagnosis' => sprintf($diagnosis, (string) $spec['operator'])]
			),
		];

	}//end validateMembershipOperand()

	/**
	 * Check a duration operand parses as an ISO-8601 duration.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateDurationOperand(array $spec, ScheduledFilterPosition $position): array {
		$operand = $spec['value'];
		if (is_string($operand) === true && $this->parseDuration(duration: (string) $operand) !== null) {
			return [];
		}

		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-duration',
				finding: $this->operandFinding(spec: $spec, requires: 'an ISO-8601 duration (e.g. "P7D", "PT24H")')
			),
		];

	}//end validateDurationOperand()

	/**
	 * Check an instant operand resolves.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateInstantOperand(array $spec, ScheduledFilterPosition $position): array {
		$operand = $spec['value'];
		if (is_string($operand) === true && $this->isResolvableInstant(value: (string) $operand) === true) {
			return [];
		}

		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-instant',
				finding: $this->operandFinding(
					spec: $spec,
					requires: '"now", an ISO-8601 date/date-time, or a signed ISO-8601 duration ("P7D" future, "-P7D" past)'
				)
			),
		];

	}//end validateInstantOperand()

	/**
	 * The finding for an operand its operator cannot use: the operand, and what the operator requires instead.
	 *
	 * @param array<string, mixed> $spec     The operator object.
	 * @param string               $requires What the operator requires, as the diagnosis names it.
	 *
	 * @return array{suffix: string, value: mixed, diagnosis: string} The finding.
	 */
	private function operandFinding(array $spec, string $requires): array {
		$diagnosis = sprintf(
			' uses operator "%s" and therefore requires %s; got %s.',
			(string) $spec['operator'],
			$requires,
			var_export($spec['value'], true)
		);
		return ['suffix' => '.value', 'value' => $spec['value'], 'diagnosis' => $diagnosis];

	}//end operandFinding()

	/**
	 * Check a scalar operand is not an array.
	 *
	 * @param array<string, mixed>    $spec     The operator object.
	 * @param ScheduledFilterPosition $position The entry.
	 *
	 * @return array<int, array<string, mixed>> Errors, empty when the operand suits.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function validateScalarOperand(array $spec, ScheduledFilterPosition $position): array {
		$operator   = (string) $spec['operator'];
		$operandKey = ScheduledFilterGrammar::operandKey($operator);
		$operand    = $spec[$operandKey];
		if (is_array($operand) === false) {
			return [];
		}

		$diagnosis = sprintf(' uses operator "%s" and therefore requires a scalar "value"; got an array.', $operator);
		return [
			$position->failure(
				code: 'notification-scheduled-bad-filter-value',
				finding: ['suffix' => '.'.$operandKey, 'value' => $operand, 'diagnosis' => $diagnosis]
			),
		];

	}//end validateScalarOperand()

	/**
	 * Report whether a reference instant can be resolved.
	 *
	 * @param string $value The instant as written.
	 *
	 * @return bool True when `now`, a parseable date, or a signed duration.
	 */
	private function isResolvableInstant(string $value): bool {
		if ($value === ScheduledFilterGrammar::INSTANT_NOW) {
			return true;
		}

		if ($this->parseDuration(duration: $value) !== null) {
			return true;
		}

		return (strtotime($value) !== false);

	}//end isResolvableInstant()

	/**
	 * Parse an ISO-8601 duration, accepting a leading `-` for the past direction.
	 *
	 * `DateInterval::__construct()` rejects a leading minus, so the sign is
	 * stripped and expressed as `invert`.
	 *
	 * @param string $duration The duration as written.
	 *
	 * @return DateInterval|null The interval, or null when unparseable.
	 */
	private function parseDuration(string $duration): ?DateInterval {
		if ($duration === '') {
			return null;
		}

		$negative = str_starts_with($duration, '-');
		$interval = $this->dateInterval(spec: substr($duration, (int) $negative));
		if ($interval !== null && $negative === true) {
			$interval->invert = 1;
		}

		return $interval;

	}//end parseDuration()

	/**
	 * An unsigned ISO-8601 duration, or null when it does not parse.
	 *
	 * @param string $spec The duration without a sign.
	 *
	 * @return DateInterval|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function dateInterval(string $spec): ?DateInterval {
		try {
			return new DateInterval($spec);
		} catch (Exception $e) {
			return null;
		}

	}//end dateInterval()

}//end class
