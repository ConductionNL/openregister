<?php

/**
 * NotificationTriggerMatcher: does a declared trigger match an event.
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
 * Decides whether a notification's `trigger` block matches one active event.
 *
 * For `calculatedChange` triggers, both `condition` (new value) and
 * `previously` (old value) must be satisfied for the rule to fire: this is
 * the boundary-crossing / debounce check.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationTriggerMatcher {

	/**
	 * Constructor.
	 *
	 * @param string               $trigger The active event type, or the app event being raised.
	 * @param array<string, mixed> $context Per-event context (e.g. `action`).
	 */
	public function __construct(
		private readonly string $trigger,
		private readonly array $context,
	) {
	}//end __construct()

	/**
	 * Whether a declared trigger matches the event.
	 *
	 * A bare string names an app-defined event (`"booking.confirmed"`): the name
	 * is the whole contract, because the app decided the event was worth raising
	 * before it called dispatch(). The trigger is untrusted annotation data
	 * straight off a schema, so any other shape that is not an array fails closed.
	 *
	 * @param mixed $triggerSpec The declared `trigger` sub-document or event name.
	 *
	 * @return bool True when the rule should fire for this event.
	 */
	public function matches(mixed $triggerSpec): bool {
		if (is_array($triggerSpec) === false) {
			return $triggerSpec === $this->trigger;
		}

		// Object form may also name an app event explicitly.
		$declaredEvent = ($triggerSpec['event'] ?? null);
		if (is_string($declaredEvent) === true && $declaredEvent !== '') {
			return $declaredEvent === $this->trigger;
		}

		if ((string) ($triggerSpec['type'] ?? '') !== $this->trigger) {
			return false;
		}

		return $this->typeMatches(triggerSpec: $triggerSpec);
	}//end matches()

	/**
	 * Apply the filter of the trigger's own type.
	 *
	 * @param array<string, mixed> $triggerSpec The declared `trigger` block.
	 *
	 * @return bool
	 */
	private function typeMatches(array $triggerSpec): bool {
		return match ($this->trigger) {
			'transition' => $this->transitionActionMatches(triggerSpec: $triggerSpec) && $this->dataFilterMatches(triggerSpec: $triggerSpec),
			'created' => $this->dataFilterMatches(triggerSpec: $triggerSpec),
			'updated' => $this->updatedTriggerMatches(triggerSpec: $triggerSpec) && $this->dataFilterMatches(triggerSpec: $triggerSpec),
			'calculatedChange' => $this->calculatedChangeMatches(triggerSpec: $triggerSpec),
			'noteAdded' => $this->noteVisibilityMatches(triggerSpec: $triggerSpec),
			default => true,
		};
	}//end typeMatches()

	/**
	 * Apply a `transition` trigger's optional `action` filter: one action or a list of them.
	 *
	 * @param array<string, mixed> $triggerSpec The declared `trigger` block.
	 *
	 * @return bool True when no action is declared or the event's action is among them.
	 */
	private function transitionActionMatches(array $triggerSpec): bool {
		if (isset($triggerSpec['action']) === false) {
			return true;
		}

		$expected = $triggerSpec['action'];
		$actual = ($this->context['action'] ?? null);
		if (is_array($expected) === true) {
			return in_array($actual, $expected, true);
		}

		return (string) $expected === (string) $actual;
	}//end transitionActionMatches()

	/**
	 * Apply a `noteAdded` trigger's optional `visibility`: the note's visibility must equal it.
	 *
	 * A rule without `visibility` matches every note. A declared visibility
	 * that is not a string, or a note whose visibility is unknown, does not
	 * match, so a rule narrowed to public notes never fires on another note.
	 *
	 * @param array<string, mixed> $triggerSpec The declared `trigger` block.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
	 */
	private function noteVisibilityMatches(array $triggerSpec): bool {
		if (array_key_exists('visibility', $triggerSpec) === false) {
			return true;
		}

		$declared = $triggerSpec['visibility'];
		$actual   = ($this->context['visibility'] ?? null);
		if (is_string($declared) === false || is_string($actual) === false || $actual === '') {
			return false;
		}

		return $declared === $actual;
	}//end noteVisibilityMatches()

	/**
	 * Apply a trigger's optional field `filter` to the object's data.
	 *
	 * The rule fires only when the created object's fields, forwarded as
	 * `_data`, satisfy the filter (e.g. `channel == "telefoon"`). A rule
	 * without a filter matches on type alone. Fail-closed when the filter is
	 * malformed or the data is absent.
	 *
	 * The same filter narrows an `updated` and a `transition` trigger: it is
	 * read against the object's data after the change, so a rule can fire on
	 * a status change of one kind of object only (`type == "callbackRequest"`).
	 *
	 * A filter without a `field` key is in the scheduled grammar (a map of
	 * fields, a list of clauses, `all`/`any`) and is evaluated by the same
	 * evaluator the scheduled path uses. Before, such a filter matched
	 * nothing, so a rule declared that way never fired (#12241 census:
	 * learniq `selfSignedUp`, `signUpRequested`).
	 *
	 * @param array<string, mixed> $triggerSpec The declared `trigger` block.
	 *
	 * @return bool
	 */
	private function dataFilterMatches(array $triggerSpec): bool {
		if (isset($triggerSpec['filter']) === false) {
			return true;
		}

		return (new TriggerDataFilter())->holds(filter: $triggerSpec['filter'], data: ($this->context['_data'] ?? null), types: $this->contextTypes());
	}//end dataFilterMatches()

	/**
	 * The declared property types the context carries, or an empty map.
	 *
	 * @return array<string, string>
	 */
	private function contextTypes(): array {
		$types = ($this->context['_types'] ?? []);
		if (is_array($types) === false) {
			return [];
		}

		return $types;
	}//end contextTypes()

	/**
	 * Apply an `updated` trigger's optional non-numeric field-change `condition`.
	 *
	 * A rule without a condition matches on type alone. Reads the old and new
	 * object data the listener forwards; fail-closed when the condition is
	 * malformed or either side is absent.
	 *
	 * @param array<string, mixed> $triggerSpec The declared `trigger` block.
	 *
	 * @return bool
	 */
	private function updatedTriggerMatches(array $triggerSpec): bool {
		if (isset($triggerSpec['condition']) === false) {
			return true;
		}

		$condition = $triggerSpec['condition'];
		$change = $this->changedObjectData();
		if (is_array($condition) === false || $change === null) {
			return false;
		}

		return (new FieldChangeCondition())->matches(condition: $condition, change: $change);
	}//end updatedTriggerMatches()

	/**
	 * Apply a `calculatedChange` trigger's boundary-crossing check.
	 *
	 * `field` names the calculated property to monitor; the NEW value must
	 * satisfy the `condition` operators and the OLD value the `previously`
	 * operators. A side that is not declared is open. Fail-closed when the
	 * field is missing or the old or new data is absent.
	 *
	 * @param array<string, mixed> $triggerSpec The declared `trigger` block.
	 *
	 * @return bool
	 */
	private function calculatedChangeMatches(array $triggerSpec): bool {
		$field = (string) ($triggerSpec['field'] ?? '');
		$change = $this->changedObjectData();
		if ($field === '' || $change === null) {
			return false;
		}

		return self::sideHolds(operators: ($triggerSpec['condition'] ?? null), value: ($change['new'][$field] ?? null))
			&& self::sideHolds(operators: ($triggerSpec['previously'] ?? null), value: ($change['old'][$field] ?? null));
	}//end calculatedChangeMatches()

	/**
	 * Whether one side of a boundary crossing holds; an undeclared side is open.
	 *
	 * @param mixed $operators The declared operators.
	 * @param mixed $value     The field value of that side.
	 *
	 * @return bool
	 */
	private static function sideHolds(mixed $operators, mixed $value): bool {
		return is_array($operators) === false
			|| (new ThresholdOperators())->allHold(value: $value, operators: $operators) === true;
	}//end sideHolds()

	/**
	 * The old and new object data an update event forwards, or null when either is absent.
	 *
	 * @return array{old: array, new: array}|null
	 */
	private function changedObjectData(): ?array {
		$newData = ($this->context['_newData'] ?? null);
		$oldData = ($this->context['_oldData'] ?? null);
		if (is_array($newData) === false || is_array($oldData) === false) {
			return null;
		}

		return ['old' => $oldData, 'new' => $newData];
	}//end changedObjectData()

}//end class
