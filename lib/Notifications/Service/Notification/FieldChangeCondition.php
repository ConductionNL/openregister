<?php

/**
 * FieldChangeCondition: does an `updated` trigger's field-change condition hold.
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
 * Evaluates a non-numeric field-change condition for an `updated` trigger.
 *
 * Compares one field's value between the old and new object data:
 *   - `changed`: matches when old != new.
 *   - `equals` (+ `value`): matches when new == value; when optional `from`
 *     is present, also requires old == from (a specific `from` -> `value`
 *     transition).
 *
 * Comparison is string-normalised, consistent with `eq`/`ne`. An
 * empty/missing `field` does not match.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class FieldChangeCondition {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $condition The `condition` sub-document (`field`, `operator`, `value`, `from`).
	 */
	public function __construct(
		private readonly array $condition,
	) {
	}//end __construct()

	/**
	 * Whether the declared change occurred between the old and new object data.
	 *
	 * @param array{old: array, new: array} $change The object's data before and after the update.
	 *
	 * @return bool True when the declared change occurred.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function matches(array $change): bool {
		$field = (string) ($this->condition['field'] ?? '');
		if ($field === '') {
			return false;
		}

		$oldText = $this->scalarText(value: ($change['old'][$field] ?? null));
		$newText = $this->scalarText(value: ($change['new'][$field] ?? null));

		return match ((string) ($this->condition['operator'] ?? 'changed')) {
			'changed' => $oldText !== $newText,
			'equals' => $this->equalsMatches(change: ['old' => $oldText, 'new' => $newText]),
			default => false,
		};
	}//end matches()

	/**
	 * Evaluate the `equals` operator of the condition.
	 *
	 * @param array{old: string, new: string} $change The old and new field value as text.
	 *
	 * @return bool
	 */
	private function equalsMatches(array $change): bool {
		if ($change['new'] !== (string) ($this->condition['value'] ?? '')) {
			return false;
		}

		return isset($this->condition['from']) === false || $change['old'] === (string) $this->condition['from'];
	}//end equalsMatches()

	/**
	 * A scalar as text; anything else as the empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function scalarText(mixed $value): string {
		$text = '';
		if (is_scalar($value) === true) {
			$text = (string) $value;
		}

		return $text;
	}//end scalarText()
}//end class
