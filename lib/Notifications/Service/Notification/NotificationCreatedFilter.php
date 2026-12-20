<?php

/**
 * NotificationCreatedFilter: does a created trigger's filter match the new object.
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
 * The `filter` of a `created` trigger against the new object's data: a clause
 * filter (as scheduled notifications write it) or one `field`/`operator`/`value` test.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationCreatedFilter {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $types The schema's property types by name.
	 */
	public function __construct(
		private readonly array $types,
	) {
	}//end __construct()

	/**
	 * Whether the filter holds for the new object.
	 *
	 * @param array<string, mixed> $filter The declared filter.
	 * @param array<string, mixed> $data   The new object's data.
	 *
	 * @return bool True when the filter holds.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function matches(array $filter, array $data): bool {
		if ($this->isClauseFilter(filter: $filter) === true) {
			$target = new ScheduledFilterTarget(objectData: $data, now: new DateTimeImmutable(), types: $this->types);

			return (new ScheduledFilterEvaluator())->matchesTarget(filter: $filter, target: $target);
		}

		return $this->createdFilterMatches(filter: $filter, data: $data);
	}//end matches()

	/**
	 * Whether a filter is in the scheduled grammar (a field map, a clause list, `all`/`any`)
	 * rather than the single `field`/`operator`/`value` form.
	 *
	 * @param array<int|string, mixed> $filter The `trigger.filter` sub-document.
	 *
	 * @return bool
	 */
	private function isClauseFilter(array $filter): bool {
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
	 * @param array<string, mixed> $filter The `trigger.filter` sub-document.
	 * @param array<string, mixed> $data   The created object's data.
	 *
	 * @return bool True when the object satisfies the filter.
	 */
	private function createdFilterMatches(array $filter, array $data): bool {
		$field = (string) ($filter['field'] ?? '');
		if ($field === '') {
			return false;
		}

		$compare = new FilterValueComparison();
		$type    = ($this->types[$field] ?? $compare->typeOf(value: ($filter['value'] ?? ($filter['values'][0] ?? null))));
		$actual  = ($data[$field] ?? null);

		return $this->operatorHolds(
			filter: $filter,
			same: fn (mixed $expected): bool => $compare->same(actual: $actual, expected: $expected, type: $type)
		);
	}//end createdFilterMatches()

	/**
	 * Whether the filter's operator holds: `in` / `notIn` against its values, anything else against its value.
	 *
	 * @param array<string, mixed>  $filter The `trigger.filter` sub-document.
	 * @param callable(mixed): bool $same   Whether the object's value matches one expected value.
	 *
	 * @return bool
	 */
	private function operatorHolds(array $filter, callable $same): bool {
		$operator = (string) ($filter['operator'] ?? 'equals');
		if ($operator !== 'in' && $operator !== 'notIn') {
			return $same($filter['value'] ?? '');
		}

		$values = ($filter['values'] ?? []);
		if (is_array($values) === false) {
			return false;
		}

		return $this->anySame(values: $values, same: $same) === ($operator === 'in');
	}//end operatorHolds()

	/**
	 * Whether any of the values matches, stopping at the first that does.
	 *
	 * @param array<int|string, mixed> $values The listed values.
	 * @param callable(mixed): bool    $same   Whether one value matches.
	 *
	 * @return bool
	 */
	private function anySame(array $values, callable $same): bool {
		foreach ($values as $value) {
			if ($same($value) === true) {
				return true;
			}
		}

		return false;
	}//end anySame()
}//end class
