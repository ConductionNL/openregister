<?php

/**
 * FieldChangeCondition: did an update change one field the way a rule declares.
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

/**
 * The non-numeric field-change `condition` of an `updated` trigger.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class FieldChangeCondition {

	/**
	 * Evaluate a non-numeric field-change condition for an `updated` trigger.
	 *
	 * Compares one field's value between the old and new object data:
	 *   - `changed`: matches when old != new.
	 *   - `equals` (+ `value`): matches when new == value; when optional `from`
	 *     is present, also requires old == from (a specific `from` -> `value`
	 *     transition).
	 *
	 * Comparison is string-normalised, consistent with `eq`/`ne`. An
	 * empty/missing `field` returns false.
	 *
	 * @param array<string, mixed>          $condition The `condition` sub-document (`field`, `operator`, `value`, `from`).
	 * @param array{old: array, new: array} $change    The object's data before and after the update.
	 *
	 * @return bool True when the declared change occurred.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function matches(array $condition, array $change): bool {
		$field = (string) ($condition['field'] ?? '');
		if ($field === '') {
			return false;
		}

		$oldText = self::scalarText(value: ($change['old'][$field] ?? null));
		$newText = self::scalarText(value: ($change['new'][$field] ?? null));

		return match ((string) ($condition['operator'] ?? 'changed')) {
			'changed' => $oldText !== $newText,
			'equals' => self::equalsConditionMatches(condition: $condition, change: ['old' => $oldText, 'new' => $newText]),
			default => false,
		};
	}//end matches()

	/**
	 * Evaluate the `equals` operator of a field-change condition.
	 *
	 * @param array<string, mixed>            $condition The condition.
	 * @param array{old: string, new: string} $change    The old and new field value as text.
	 *
	 * @return bool
	 */
	private static function equalsConditionMatches(array $condition, array $change): bool {
		if ($change['new'] !== (string) ($condition['value'] ?? '')) {
			return false;
		}

		return isset($condition['from']) === false || $change['old'] === (string) $condition['from'];
	}//end equalsConditionMatches()

	/**
	 * A scalar as text; anything else as the empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function scalarText(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return '';
	}//end scalarText()
}//end class
