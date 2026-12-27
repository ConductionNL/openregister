<?php

/**
 * Calendar range value check
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Formats
 * @package  OCA\OpenRegister\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/extended-field-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Formats;

use DateTimeImmutable;
use Throwable;

/**
 * Checks a `calendar-range` value: an object `{ start, end }`, both present,
 * both in the property's declared format, and `end` not before `start`.
 *
 * The format is `date` (`YYYY-MM-DD`) or `date-time`, the default, which
 * accepts what the `date-time` string format accepts.
 *
 * @spec openspec/specs/extended-field-types/spec.md
 */
final class CalendarRangeValue {

	/**
	 * A calendar date, `YYYY-MM-DD`.
	 *
	 * @var string
	 */
	private const DATE_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})$/D';

	/**
	 * The two members of a range, in the order they are checked.
	 *
	 * @var array<int, string>
	 */
	private const MEMBERS = ['start', 'end'];

	/**
	 * What is wrong with a range value, or null when it is valid.
	 *
	 * @param mixed             $value    The submitted value.
	 * @param FormattedProperty $property The property name and its declared `format` (null => date-time).
	 *
	 * @return string|null Null on success, or the 422 message naming the property.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md
	 */
	public function validate(mixed $value, FormattedProperty $property): ?string {
		$name = $property->name;
		if ($this->isRangeObject(value: $value) === false) {
			return "Property '{$name}': calendar-range must be an object with 'start' and 'end'";
		}

		$problem = $this->firstMemberProblem(value: $value, format: $this->formatOf(property: $property));
		if ($problem !== null) {
			return str_replace('{name}', $name, $problem);
		}

		return $this->orderProblem(start: $value['start'], end: $value['end'], name: $name);
	}//end validate()

	/**
	 * Whether the value is an object (an associative array or an empty one), the only shape a range takes.
	 *
	 * @param mixed $value The submitted value.
	 *
	 * @return bool True for an array that is not a non-empty list.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md
	 */
	private function isRangeObject(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isRangeObject()

	/**
	 * The format both members must match: `date` when the property declares it, `date-time` otherwise.
	 *
	 * @param FormattedProperty $property The property name and its declared `format`.
	 *
	 * @return string `date` or `date-time`.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md
	 */
	private function formatOf(FormattedProperty $property): string {
		if ($property->format === 'date') {
			return 'date';
		}

		return 'date-time';
	}//end formatOf()

	/**
	 * What is wrong with the first member that has a problem, `start` before `end`.
	 *
	 * @param array  $value  The range object.
	 * @param string $format `date` or `date-time`.
	 *
	 * @return string|null Null when both members are present and in the format.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md
	 */
	private function firstMemberProblem(array $value, string $format): ?string {
		foreach (self::MEMBERS as $member) {
			$problem = $this->memberProblem(value: $value, member: $member, format: $format);
			if ($problem !== null) {
				return $problem;
			}
		}

		return null;
	}//end firstMemberProblem()

	/**
	 * What is wrong with one member of a range, with `{name}` standing for the property.
	 *
	 * @param array  $value  The range object.
	 * @param string $member `start` or `end`.
	 * @param string $format `date` or `date-time`.
	 *
	 * @return string|null Null when the member is present and in the format.
	 */
	private function memberProblem(array $value, string $member, string $format): ?string {
		if ($this->isMissing(value: $value, member: $member) === true) {
			return "Property '{name}': calendar-range is missing '{$member}'";
		}

		return $this->formatProblem(member: [$member => $value[$member]], format: $format);
	}//end memberProblem()

	/**
	 * What is wrong with a present member's format, with `{name}` standing for the property.
	 *
	 * @param array  $member The member's name (`start` or `end`) and its value, as one pair.
	 * @param string $format `date` or `date-time`.
	 *
	 * @return string|null Null when the member's value is in the format.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md
	 */
	private function formatProblem(array $member, string $format): string|null {
		$name  = array_key_first($member);
		$value = $member[$name];
		if ($format === 'date' && $this->isDate(value: $value) === false) {
			return "Property '{name}' declared format 'date'; '{$name}' must match YYYY-MM-DD";
		}

		if ($format === 'date-time' && (new Iso8601DateTimeFormat())->validate(data: $value) === false) {
			return "Property '{name}' declared format 'date-time'; '{$name}' must be an ISO 8601 date-time";
		}

		return null;
	}//end formatProblem()

	/**
	 * Whether a member is absent, null or an empty string.
	 *
	 * @param array<string, mixed> $value  The range value.
	 * @param string               $member `start` or `end`.
	 *
	 * @return bool
	 */
	private function isMissing(array $value, string $member): bool {
		return array_key_exists($member, $value) === false || $value[$member] === null || $value[$member] === '';
	}//end isMissing()

	/**
	 * Whether a value is a real calendar date written as `YYYY-MM-DD`.
	 *
	 * @param mixed $value The member value.
	 *
	 * @return bool
	 */
	private function isDate(mixed $value): bool {
		if (is_string($value) === false || preg_match(self::DATE_PATTERN, $value, $parts) !== 1) {
			return false;
		}

		return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
	}//end isDate()

	/**
	 * The refusal when the range ends before it starts, else null.
	 *
	 * Both members have passed their format check, so they parse; the
	 * comparison is on the instant, so offsets in different zones compare
	 * correctly.
	 *
	 * @param string $start The start member.
	 * @param string $end   The end member.
	 * @param string $name  The property name.
	 *
	 * @return string|null
	 */
	private function orderProblem(string $start, string $end, string $name): ?string {
		try {
			$ends = new DateTimeImmutable($end);
			$starts = new DateTimeImmutable($start);
		} catch (Throwable $e) {
			return "Property '{$name}': calendar-range 'start' and 'end' must be dates";
		}

		if ($ends < $starts) {
			return "Property '{$name}': calendar-range 'end' ({$end}) must be >= 'start' ({$start})";
		}

		return null;
	}//end orderProblem()
}//end class
