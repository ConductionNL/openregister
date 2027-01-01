<?php

/**
 * TriggerDataFilter: does an object's data satisfy a trigger's `filter`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateTimeImmutable;

/**
 * Evaluates a trigger's `filter` against an object's data.
 *
 * Two shapes: the single-field `{ field, operator, value|values }` form and the
 * scheduled grammar (a field map, a clause list, `all`/`any`). Split out of
 * NotificationTriggerMatcher, which asks it for `created`, `updated` and
 * `transition` triggers.
 *
 * @spec openspec/changes/notification-filter-on-change-triggers/specs/notificatie-engine/spec.md#requirement-a-trigger-filter-narrows-updated-and-transition-rules
 */
final class TriggerDataFilter {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $types Declared property types by name; a field without one is read as the filter value's own type.
	 */
	public function __construct(
		private readonly array $types = [],
	) {
	}//end __construct()

	/**
	 * Whether the data satisfies the filter. Fail-closed when either is not an array.
	 *
	 * @param mixed $filter The declared `trigger.filter`.
	 * @param mixed $data   The object's data.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/notification-filter-on-change-triggers/specs/notificatie-engine/spec.md#requirement-a-trigger-filter-narrows-updated-and-transition-rules
	 */
	public function holds(mixed $filter, mixed $data): bool {
		if (is_array($filter) === false || is_array($data) === false) {
			return false;
		}

		if (self::isClauseFilter(filter: $filter) === true) {
			return self::clauseFilterMatches(filter: $filter, data: $data, types: $this->types);
		}

		return self::createdFilterMatches(filter: $filter, data: $data, types: $this->types);
	}//end holds()

	/**
	 * Whether the created object's data matches a clause filter, evaluated as the scheduled triggers evaluate it.
	 *
	 * @param array<mixed>         $filter The clause filter.
	 * @param array<string, mixed> $data   The created object's data.
	 * @param array<string, string> $types  The context's property types.
	 *
	 * @return bool
	 */
	private static function clauseFilterMatches(array $filter, array $data, array $types): bool {
		$target = new ScheduledFilterTarget(objectData: $data, now: new DateTimeImmutable(), types: $types);

		return (new ScheduledFilterEvaluator())->matchesTarget(filter: $filter, target: $target);
	}//end clauseFilterMatches()

	/**
	 * Whether a filter is in the scheduled grammar (a field map, a clause list, `all`/`any`)
	 * rather than the single `field`/`operator`/`value` form.
	 *
	 * @param array<int|string, mixed> $filter The `trigger.filter` sub-document.
	 *
	 * @return bool
	 */
	private static function isClauseFilter(array $filter): bool {
		return array_key_exists('field', $filter) === false && $filter !== [];
	}//end isClauseFilter()

	/**
	 * Evaluate a `created`-trigger field filter against the created object's data.
	 *
	 * Supports the contract's single-field shape `{ field, operator, value|values }`
	 * with operators `equals` (default), `in`, and `notIn`. Both sides are read
	 * as the field's declared type, else as the filter value's own type
	 * (notification-created-filter-type-aware-comparison): a string reads a
	 * missing or null value as '', a number compares numerically and a boolean
	 * as a boolean. A value that cannot be read as the type is compared as
	 * text, as before. A filter naming no field fails closed.
	 *
	 * @param array<string, mixed>  $filter The `trigger.filter` sub-document.
	 * @param array<string, mixed>  $data   The created object's data.
	 * @param array<string, string> $types  Declared property types by name.
	 *
	 * @return bool True when the object satisfies the filter.
	 */
	private static function createdFilterMatches(array $filter, array $data, array $types = []): bool {
		$field = (string) ($filter['field'] ?? '');
		if ($field === '') {
			return false;
		}

		$read = [
			'actual' => ($data[$field] ?? null),
			'type'   => ($types[$field] ?? self::filterValueType(filter: $filter)),
		];

		return self::operatorMatches(filter: $filter, read: $read);
	}//end createdFilterMatches()

	/**
	 * The type of a filter's own value: its `value`, else its first listed value.
	 *
	 * @param array<string, mixed> $filter The `trigger.filter` sub-document.
	 *
	 * @return string The comparison type.
	 */
	private static function filterValueType(array $filter): string {
		return (new FilterValueComparison())->typeOf(value: ($filter['value'] ?? ($filter['values'][0] ?? null)));
	}//end filterValueType()

	/**
	 * Whether the object's value satisfies the filter's operator: equals (the
	 * default), in or notIn.
	 *
	 * @param array<string, mixed>                $filter The `trigger.filter` sub-document.
	 * @param array{actual: mixed, type: string} $read   The object's value and the type both sides are read as.
	 *
	 * @return bool
	 */
	private static function operatorMatches(array $filter, array $read): bool {
		$operator = (string) ($filter['operator'] ?? 'equals');
		if (in_array($operator, ['in', 'notIn'], true) === true) {
			return self::membershipMatches(values: ($filter['values'] ?? []), within: ($operator === 'in'), read: $read);
		}

		return (new FilterValueComparison())->same(read: $read, expected: ($filter['value'] ?? ''));
	}//end operatorMatches()

	/**
	 * Whether a value is in (or, for notIn, absent from) a filter's values.
	 *
	 * @param mixed                              $values The filter's values; anything but a list never matches.
	 * @param bool                               $within True for the in operator, false for notIn.
	 * @param array{actual: mixed, type: string} $read   The object's value and the type both sides are read as.
	 *
	 * @return bool
	 */
	private static function membershipMatches(mixed $values, bool $within, array $read): bool {
		if (is_array($values) === false) {
			return false;
		}

		$compare = new FilterValueComparison();
		$present = self::anySame(values: $values, same: static fn (mixed $value): bool => $compare->same(read: $read, expected: $value));

		return $present === $within;
	}//end membershipMatches()

	/**
	 * Whether any of the values matches, stopping at the first that does.
	 *
	 * @param array<int|string, mixed> $values The listed values.
	 * @param callable(mixed): bool    $same   Whether one value matches.
	 *
	 * @return bool
	 */
	private static function anySame(array $values, callable $same): bool {
		foreach ($values as $value) {
			if ($same($value) === true) {
				return true;
			}
		}

		return false;
	}//end anySame()
}//end class
