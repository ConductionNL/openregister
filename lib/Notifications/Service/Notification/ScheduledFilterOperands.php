<?php

/**
 * Checks the operand of a scheduled-trigger filter operator.
 *
 * The operand half of ScheduledFilterParser: a membership operator needs a
 * non-empty list, a duration operator an ISO-8601 duration, an instant
 * operator `now`, a date or a signed duration, and every other operator a
 * scalar. Each check returns the error that explains its own rejection, so
 * the accept decision and its explanation stay together.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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
 * Checks that an operand suits its operator.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledFilterOperands {
	/**
	 * Why an instant operand was refused: the operator, then the operand as given.
	 *
	 * @var string
	 */
	private const INSTANT_DIAGNOSIS = ' uses operator "%s" and therefore requires "now", an ISO-8601 '
		.'date/date-time, or a signed ISO-8601 duration ("P7D" future, "-P7D" past); got %s.';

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
	public function errorsOf(array $spec, ScheduledFilterPosition $position): array {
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

	}//end errorsOf()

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

		$diagnosis = sprintf(' uses operator "%s" and therefore requires "values" to be a non-empty list.', (string) $spec['operator']);
		return $this->failed(
			position: $position,
			finding: ['code' => 'notification-scheduled-bad-filter-values', 'suffix' => '.values', 'value' => $operand, 'diagnosis' => $diagnosis]
		);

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

		$diagnosis = sprintf(
			' uses operator "%s" and therefore requires an ISO-8601 duration (e.g. "P7D", "PT24H"); got %s.',
			(string) $spec['operator'],
			var_export($operand, true)
		);
		return $this->failed(
			position: $position,
			finding: ['code' => 'notification-scheduled-bad-filter-duration', 'suffix' => '.value', 'value' => $operand, 'diagnosis' => $diagnosis]
		);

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

		$diagnosis = sprintf(
			self::INSTANT_DIAGNOSIS,
			(string) $spec['operator'],
			var_export($operand, true)
		);
		return $this->failed(
			position: $position,
			finding: ['code' => 'notification-scheduled-bad-filter-instant', 'suffix' => '.value', 'value' => $operand, 'diagnosis' => $diagnosis]
		);

	}//end validateInstantOperand()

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
		// Membership operators are checked first, so a scalar operator's operand is always under `value`.
		$operator = (string) $spec['operator'];
		$operand  = $spec['value'];
		if (is_array($operand) === false) {
			return [];
		}

		$diagnosis = sprintf(' uses operator "%s" and therefore requires a scalar "value"; got an array.', $operator);
		return $this->failed(
			position: $position,
			finding: ['code' => 'notification-scheduled-bad-filter-value', 'suffix' => '.value', 'value' => $operand, 'diagnosis' => $diagnosis]
		);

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

	/**
	 * The one-error list that rejects an operand.
	 *
	 * @param ScheduledFilterPosition $position The entry.
	 * @param array<string, mixed>    $finding  The error code under `code`, and the suffix, value and diagnosis.
	 *
	 * @return array<int, array<string, mixed>> The error.
	 */
	private function failed(ScheduledFilterPosition $position, array $finding): array {
		$code = (string) $finding['code'];
		unset($finding['code']);

		return [$position->failure(code: $code, finding: $finding)];
	}//end failed()
}//end class
