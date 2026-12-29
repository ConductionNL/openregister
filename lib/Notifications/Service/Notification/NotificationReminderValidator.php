<?php

/**
 * NotificationReminderValidator: the `reminder` block of a notification rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\TimerUnits;

/**
 * Validates a reminder declared on a notification rule, at schema save.
 *
 * A reminder counts from a date property of the object (`anchor`) by an
 * `offset` in the timers' `{value, unit}` shape, may repeat at an `interval`
 * up to a `max`, and may stop itself on a `stopWhen` condition in the
 * scheduled trigger's filter grammar:
 *
 * ```json
 * "reminder": {
 *   "anchor": "hearingDate",
 *   "offset": {"value": -3, "unit": "businessDays"},
 *   "repeat": {"interval": {"value": 7, "unit": "calendarDays"}, "max": 3},
 *   "stopWhen": {"status": {"operator": "equals", "value": "closed"}}
 * }
 * ```
 *
 * A repeat without a maximum is refused: a reminder that cannot end is a
 * mailing list nobody can leave.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationReminderValidator {

	/**
	 * JSON-schema formats that hold a date.
	 */
	private const DATE_FORMATS = ['date', 'date-time'];

	/**
	 * Property types that hold a date on their own.
	 */
	private const DATE_TYPES = ['date', 'datetime', 'date-time'];

	/**
	 * Constructor.
	 *
	 * @param ScheduledFilterParser $filterParser Parses the stop condition.
	 */
	public function __construct(
		private readonly ScheduledFilterParser $filterParser,
	) {
	}//end __construct()

	/**
	 * The errors of a rule's reminder; none when the rule declares no reminder.
	 *
	 * @param NotificationRuleContext $rule The rule and the schema it is declared on.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function validate(NotificationRuleContext $rule): array {
		if (array_key_exists('reminder', $rule->spec) === false) {
			return [];
		}

		$reminder = $rule->spec['reminder'];
		if (is_array($reminder) === false || $reminder === [] || array_is_list($reminder) === true) {
			return [$this->error(rule: $rule, refused: ['reminder', $reminder], message: 'reminder must be an object')];
		}

		return array_merge(
			$this->anchorErrors(rule: $rule, anchor: ($reminder['anchor'] ?? null)),
			$this->amountErrors(rule: $rule, refused: ['reminder.offset', ($reminder['offset'] ?? null)]),
			$this->repeatErrors(rule: $rule, reminder: $reminder),
			$this->stopErrors(rule: $rule, reminder: $reminder)
		);
	}//end validate()

	/**
	 * The anchor must name a date property the schema declares.
	 *
	 * @param NotificationRuleContext $rule   The rule.
	 * @param mixed                   $anchor The declared anchor.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function anchorErrors(NotificationRuleContext $rule, mixed $anchor): array {
		if (is_string($anchor) === false || $anchor === '') {
			return [$this->error(rule: $rule, refused: ['reminder.anchor', $anchor], message: 'reminder.anchor must name a date property')];
		}

		$problem = self::anchorProblem(rule: $rule, anchor: $anchor);
		if ($problem === null) {
			return [];
		}

		return [$this->error(rule: $rule, refused: ['reminder.anchor', $anchor], message: sprintf($problem, $anchor))];
	}//end anchorErrors()

	/**
	 * What is wrong with a named anchor, as a format taking the name; null when it names a date property.
	 *
	 * @param NotificationRuleContext $rule   The rule.
	 * @param string                  $anchor The declared anchor.
	 *
	 * @return string|null
	 */
	private static function anchorProblem(NotificationRuleContext $rule, string $anchor): ?string {
		if (array_key_exists($anchor, $rule->schema->properties) === false) {
			return 'reminder.anchor "%s" is not a property of this schema';
		}

		if (self::isDate(property: $rule->schema->properties[$anchor]) === false) {
			return 'reminder.anchor "%s" is not a date property';
		}

		return null;
	}//end anchorProblem()

	/**
	 * An interval is an amount whose value is also above zero; a zero or negative number is refused before its unit is read.
	 *
	 * @param NotificationRuleContext    $rule    The rule.
	 * @param array{0: string, 1: mixed} $refused The field path, for the error, and the declared amount.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function intervalErrors(NotificationRuleContext $rule, array $refused): array {
		[$field, $amount] = $refused;
		[$value] = self::amountParts(amount: $amount);
		if (self::isNumber(value: $value) === true && $value <= 0) {
			return [$this->error(rule: $rule, refused: $refused, message: sprintf('%s.value must be above zero', $field))];
		}

		return $this->amountErrors(rule: $rule, refused: $refused);
	}//end intervalErrors()

	/**
	 * An amount must be `{value, unit}` with a number and a timer unit.
	 *
	 * @param NotificationRuleContext    $rule    The rule.
	 * @param array{0: string, 1: mixed} $refused The field path, for the error, and the declared amount.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function amountErrors(NotificationRuleContext $rule, array $refused): array {
		[$field, $amount] = $refused;
		[$value, $unit] = self::amountParts(amount: $amount);
		$problem        = (self::valueProblem(field: $field, value: $value) ?? self::unitProblem(field: $field, unit: $unit));
		if ($problem === null) {
			return [];
		}

		return [$this->error(rule: $rule, refused: $refused, message: $problem)];
	}//end amountErrors()

	/**
	 * The value and the unit of a declared amount; both null when it is not an object.
	 *
	 * @param mixed $amount The declared amount.
	 *
	 * @return array{0: mixed, 1: mixed}
	 */
	private static function amountParts(mixed $amount): array {
		if (is_array($amount) === false) {
			return [null, null];
		}

		return [($amount['value'] ?? null), ($amount['unit'] ?? null)];
	}//end amountParts()

	/**
	 * What is wrong with an amount's value: not a number.
	 *
	 * @param string $field The field path, for the message.
	 * @param mixed  $value The declared value.
	 *
	 * @return string|null Null when the value is a number.
	 */
	private static function valueProblem(string $field, mixed $value): ?string {
		if (self::isNumber(value: $value) === false) {
			return sprintf('%s must be {"value": <number>, "unit": <unit>}', $field);
		}

		return null;
	}//end valueProblem()

	/**
	 * Whether a declared value is a number.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return bool
	 */
	private static function isNumber(mixed $value): bool {
		return is_int($value) === true || is_float($value) === true;
	}//end isNumber()

	/**
	 * What is wrong with an amount's unit: not a timer unit.
	 *
	 * @param string $field The field path, for the message.
	 * @param mixed  $unit  The declared unit.
	 *
	 * @return string|null Null when the unit is a timer unit.
	 */
	private static function unitProblem(string $field, mixed $unit): ?string {
		if (in_array($unit, TimerUnits::UNITS, true) === false) {
			return sprintf('%s.unit must be one of [%s]', $field, implode(', ', TimerUnits::UNITS));
		}

		return null;
	}//end unitProblem()

	/**
	 * A repeat declares a positive interval and a maximum of at least one.
	 *
	 * @param NotificationRuleContext $rule     The rule.
	 * @param array<string, mixed>    $reminder The reminder block.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function repeatErrors(NotificationRuleContext $rule, array $reminder): array {
		if (array_key_exists('repeat', $reminder) === false) {
			return [];
		}

		$repeat = $reminder['repeat'];
		if (is_array($repeat) === false) {
			return [$this->error(rule: $rule, refused: ['reminder.repeat', $repeat], message: 'reminder.repeat must be an object with interval and max')];
		}

		$errors = $this->intervalErrors(rule: $rule, refused: ['reminder.repeat.interval', ($repeat['interval'] ?? null)]);
		return array_merge($errors, $this->repeatMaxErrors(rule: $rule, max: ($repeat['max'] ?? null)));
	}//end repeatErrors()

	/**
	 * A repeat's maximum is a whole number of at least one, so a repeating reminder can end.
	 *
	 * @param NotificationRuleContext $rule The rule.
	 * @param mixed                   $max  The declared maximum.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function repeatMaxErrors(NotificationRuleContext $rule, mixed $max): array {
		if (is_int($max) === true && $max >= 1) {
			return [];
		}

		return [
			$this->error(
				rule: $rule,
				refused: ['reminder.repeat.max', $max],
				message: 'reminder.repeat needs a max of at least 1: a repeating reminder must be able to end'
			),
		];
	}//end repeatMaxErrors()

	/**
	 * A stop condition is a filter in the scheduled trigger's grammar.
	 *
	 * @param NotificationRuleContext $rule     The rule.
	 * @param array<string, mixed>    $reminder The reminder block.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function stopErrors(NotificationRuleContext $rule, array $reminder): array {
		if (array_key_exists('stopWhen', $reminder) === false) {
			return [];
		}

		$stopWhen = $reminder['stopWhen'];
		if (is_array($stopWhen) === false || $stopWhen === []) {
			return [$this->error(rule: $rule, refused: ['reminder.stopWhen', $stopWhen], message: 'reminder.stopWhen must be a non-empty filter')];
		}

		// The parser names the paths of a trigger filter; these are the stop
		// condition's, so the field and the message say so.
		return array_map(
			static fn (array $error): array => self::asStopError(error: $error),
			$this->filterParser->parse(filter: $stopWhen, ruleKey: $rule->name)['errors']
		);
	}//end stopErrors()

	/**
	 * A filter error renamed to the stop condition's paths.
	 *
	 * @param array<string, mixed> $error One error of the filter parser.
	 *
	 * @return array<string, mixed>
	 */
	private static function asStopError(array $error): array {
		foreach ($error as $key => $part) {
			if (is_string($part) === true) {
				$error[$key] = str_replace('trigger.filter', 'reminder.stopWhen', $part);
			}
		}

		return $error;
	}//end asStopError()

	/**
	 * Whether a property declaration holds a date.
	 *
	 * @param mixed $property The property declaration.
	 *
	 * @return bool
	 */
	private static function isDate(mixed $property): bool {
		if (is_array($property) === false) {
			return false;
		}

		$format = $property['format'] ?? null;
		$type   = $property['type'] ?? null;

		return (is_string($format) === true && in_array($format, self::DATE_FORMATS, true) === true)
			|| (is_string($type) === true && in_array($type, self::DATE_TYPES, true) === true);
	}//end isDate()

	/**
	 * One error in the shape the annotation validator answers.
	 *
	 * @param NotificationRuleContext    $rule    The rule.
	 * @param array{0: string, 1: mixed} $refused The field path and the refused value.
	 * @param string                     $message What is wrong, without the rule name.
	 *
	 * @return array<string, mixed>
	 */
	private function error(NotificationRuleContext $rule, array $refused, string $message): array {
		[$field, $value] = $refused;

		return [
			'code' => 'notification-reminder-invalid',
			'ruleKey' => $rule->name,
			'field' => $field,
			'value' => $value,
			'message' => sprintf('Notification "%s": %s.', $rule->name, $message),
		];
	}//end error()
}//end class
