<?php

/**
 * OpenRegister ReportConditionValues
 *
 * How a report condition compares two values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * How a report condition compares two values of one object.
 *
 * An empty value never compares. Two dates compare as moments, or as calendar
 * days when one side is `TODAY`; two numbers compare as numbers; anything else
 * as text. A date against a value that is not a date does not compare.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportConditionValues {

	/**
	 * A date value without a time, or with one.
	 *
	 * @var string
	 */
	private const DATE_SHAPE = '/^\d{4}-\d{2}-\d{2}/';

	/**
	 * Whether a comparison has `TODAY`, `PERIOD_START` or `PERIOD_END` on one side: it compares calendar days.
	 *
	 * @param array<string, mixed> $node The comparison.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function comparesDays(array $node): bool {
		foreach ([$node['left'], $node['right']] as $operand) {
			if ($operand === ['today' => true] || array_key_exists('period', $operand) === true) {
				return true;
			}
		}

		return false;
	}//end comparesDays()


	/**
	 * Whether a value counts as empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function isEmptyValue(mixed $value): bool {
		return self::isEmpty(value: $value);
	}//end isEmptyValue()

	/**
	 * Compare two values; false when either is empty.
	 *
	 * @param ReportValuePair $pair     The two values.
	 * @param string          $operator The comparison.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function compareValues(ReportValuePair $pair, string $operator): bool {
		if (self::isEmpty(value: $pair->left) === true || self::isEmpty(value: $pair->right) === true) {
			return false;
		}

		$order = self::order(pair: $pair);
		if ($order === null) {
			return false;
		}

		return self::holds(order: $order, operator: $operator);
	}//end compareValues()

	/**
	 * Whether a value counts as empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean
	 */
	private static function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmpty()

	/**
	 * Whether an order satisfies a comparison operator.
	 *
	 * @param integer $order    Negative, zero or positive.
	 * @param string  $operator The comparison.
	 *
	 * @return boolean
	 */
	private static function holds(int $order, string $operator): bool {
		return match ($operator) {
			'<' => $order < 0,
			'<=' => $order <= 0,
			'>' => $order > 0,
			'>=' => $order >= 0,
			'=' => $order === 0,
			default => $order !== 0,
		};
	}//end holds()

	/**
	 * The order of two filled values: dates as moments, numbers as numbers, else text.
	 *
	 * @param ReportValuePair $pair The two values.
	 *
	 * @return integer|null Negative, zero or positive; null when only one side is a date.
	 */
	private static function order(ReportValuePair $pair): ?int {
		$dates = (int) self::isDate(value: $pair->left) + (int) self::isDate(value: $pair->right);
		if ($dates === 2) {
			return self::dateOrder(pair: $pair);
		}

		if ($dates === 1) {
			return null;
		}

		return self::plainOrder(left: $pair->left, right: $pair->right);
	}//end order()

	/**
	 * The order of two values that are not dates: numbers as numbers, else as text.
	 *
	 * @param mixed $left  The left value.
	 * @param mixed $right The right value.
	 *
	 * @return integer|null Null when a side is not a scalar.
	 */
	private static function plainOrder(mixed $left, mixed $right): ?int {
		if (is_numeric($left) === true && is_numeric($right) === true) {
			return ((float) $left <=> (float) $right);
		}

		return self::textOrder(left: $left, right: $right);
	}//end plainOrder()

	/**
	 * The order of two scalars as text.
	 *
	 * @param mixed $left  The left value.
	 * @param mixed $right The right value.
	 *
	 * @return integer|null Null when a side is not a scalar.
	 */
	private static function textOrder(mixed $left, mixed $right): ?int {
		if (is_scalar($left) === false || is_scalar($right) === false) {
			return null;
		}

		return strcmp((string) $left, (string) $right) <=> 0;
	}//end textOrder()

	/**
	 * Whether a value is a date: a moment, or text that starts as `YYYY-MM-DD`.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean
	 */
	private static function isDate(mixed $value): bool {
		return $value instanceof DateTimeInterface
			|| (is_string($value) === true && preg_match(self::DATE_SHAPE, $value) === 1);
	}//end isDate()

	/**
	 * The order of two dates, as moments or as calendar days.
	 *
	 * @param ReportValuePair $pair The two values.
	 *
	 * @return integer|null Null when one side is not a date.
	 */
	private static function dateOrder(ReportValuePair $pair): ?int {
		$first  = ReportMoment::of(value: $pair->left);
		$second = ReportMoment::of(value: $pair->right);
		if ($first === null || $second === null) {
			return null;
		}

		if ($pair->byDay === false) {
			return $first->getTimestamp() <=> $second->getTimestamp();
		}

		$zone = self::dayZone(pair: $pair, fallback: $first->getTimezone());
		return self::dayOf(moment: $first, zone: $zone) <=> self::dayOf(moment: $second, zone: $zone);
	}//end dateOrder()

	/**
	 * The time zone calendar days are compared in: the left moment's, else the right one's, else the fallback.
	 *
	 * @param ReportValuePair $pair     The two values.
	 * @param DateTimeZone    $fallback The zone when neither side is a moment.
	 *
	 * @return DateTimeZone
	 */
	private static function dayZone(ReportValuePair $pair, DateTimeZone $fallback): DateTimeZone {
		if ($pair->left instanceof DateTimeInterface) {
			return $pair->left->getTimezone();
		}

		if ($pair->right instanceof DateTimeInterface) {
			return $pair->right->getTimezone();
		}

		return $fallback;
	}//end dayZone()

	/**
	 * The calendar day of a moment in a time zone, as `YYYY-MM-DD`.
	 *
	 * @param DateTimeInterface $moment The moment.
	 * @param DateTimeZone      $zone   The time zone.
	 *
	 * @return string
	 */
	private static function dayOf(DateTimeInterface $moment, DateTimeZone $zone): string {
		return DateTimeImmutable::createFromInterface($moment)->setTimezone($zone)->format('Y-m-d');
	}//end dayOf()
}//end class
