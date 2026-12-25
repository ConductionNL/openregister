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
	 * Whether a comparison has `TODAY` on one side.
	 *
	 * @param array<string, mixed> $node The comparison.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function comparesDays(array $node): bool {
		return $node['left'] === ['today' => true] || $node['right'] === ['today' => true];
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
	 * @param mixed   $left     The left value.
	 * @param mixed   $right    The right value.
	 * @param string  $operator The comparison.
	 * @param boolean $byDay    Whether to compare calendar days.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function compareValues(mixed $left, mixed $right, string $operator, bool $byDay): bool {
		return self::compare(left: $left, right: $right, operator: $operator, byDay: $byDay);
	}//end compareValues()

	/**
	 * Whether a value counts as empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private static function isEmpty(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmpty()

	/**
	 * Compare two values; false when either is empty.
	 *
	 * @param mixed   $left     The left value.
	 * @param mixed   $right    The right value.
	 * @param string  $operator The comparison.
	 * @param boolean $byDay    Whether to compare calendar days (a side is `TODAY`).
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private static function compare(mixed $left, mixed $right, string $operator, bool $byDay): bool {
		if (self::isEmpty(value: $left) === true || self::isEmpty(value: $right) === true) {
			return false;
		}

		$order = self::order(left: $left, right: $right, byDay: $byDay);
		if ($order === null) {
			return false;
		}

		return match ($operator) {
			'<' => $order < 0,
			'<=' => $order <= 0,
			'>' => $order > 0,
			'>=' => $order >= 0,
			'=' => $order === 0,
			default => $order !== 0,
		};
	}//end compare()

	/**
	 * The order of two filled values: dates as moments, numbers as numbers, else text.
	 *
	 * @param mixed   $left  The left value.
	 * @param mixed   $right The right value.
	 * @param boolean $byDay Whether to compare calendar days.
	 *
	 * @return integer|null Negative, zero or positive; null when only one side is a date.
	 */
	private static function order(mixed $left, mixed $right, bool $byDay): ?int {
		$dates = (int) self::isDate(value: $left) + (int) self::isDate(value: $right);
		if ($dates === 2) {
			return self::dateOrder(left: $left, right: $right, byDay: $byDay);
		}

		if ($dates === 1) {
			return null;
		}

		if (is_numeric($left) === true && is_numeric($right) === true) {
			return ((float) $left <=> (float) $right);
		}

		if (is_scalar($left) === false || is_scalar($right) === false) {
			return null;
		}

		return strcmp((string) $left, (string) $right) <=> 0;
	}//end order()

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
	 * The order of two dates.
	 *
	 * @param mixed   $left  The left value.
	 * @param mixed   $right The right value.
	 * @param boolean $byDay Whether to compare calendar days in the render date's time zone.
	 *
	 * @return integer|null Null when one side is not a date.
	 */
	private static function dateOrder(mixed $left, mixed $right, bool $byDay): ?int {
		$first  = ReportMoment::of(value: $left);
		$second = ReportMoment::of(value: $right);
		if ($first === null || $second === null) {
			return null;
		}

		if ($byDay === true) {
			$zone = $first->getTimezone();
			if ($right instanceof DateTimeInterface) {
				$zone = $right->getTimezone();
			}

			if ($left instanceof DateTimeInterface) {
				$zone = $left->getTimezone();
			}

			return self::dayOf(moment: $first, zone: $zone) <=> self::dayOf(moment: $second, zone: $zone);
		}

		return $first->getTimestamp() <=> $second->getTimestamp();
	}//end dateOrder()

	/**
	 * The calendar day of a moment in a time zone, as `YYYY-MM-DD`.
	 *
	 * @param DateTimeInterface $moment The moment.
	 * @param DateTimeZone     $zone   The time zone.
	 *
	 * @return string
	 */
	private static function dayOf(DateTimeInterface $moment, DateTimeZone $zone): string {
		return DateTimeImmutable::createFromInterface($moment)->setTimezone($zone)->format('Y-m-d');
	}//end dayOf()
}//end class
