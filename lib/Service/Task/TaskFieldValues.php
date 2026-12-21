<?php

/**
 * The value checks and coercions a task's boundary data goes through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskValidationException;
use Throwable;

/**
 * Check and coerce single boundary values: strings, ints, arrays, dates, behaviours and checklists.
 *
 * Pure: no state, no collaborators. Split from TaskBuilder, which decides
 * which field goes through which check; refusals and messages unchanged.
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
final class TaskFieldValues {

	/**
	 * A declared behaviour: one value of the reserved outcome vocabulary.
	 *
	 * @param mixed $value The incoming value.
	 * @param string $field The field name, for the refusal message.
	 *
	 * @return string|null The validated behaviour, or null for absent.
	 *
	 * @throws TaskValidationException When present but outside the vocabulary.
	 *
	 * @spec openspec/specs/task-expiry-and-outcomes/spec.md#requirement-a-task-declares-its-timeout-and-reject-behaviour-in-one-vocabulary
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function validBehaviour(mixed $value, string $field): ?string {
		$behaviour = $this->stringOrNull(value: $value);
		if ($behaviour === null) {
			return null;
		}

		if (in_array($behaviour, Task::OUTCOME_BEHAVIOURS, true) === false) {
			throw self::behaviourRefusal(behaviour: $behaviour, field: $field);
		}

		return $behaviour;
	}//end validBehaviour()

	/**
	 * The refusal for a behaviour outside the outcome vocabulary.
	 *
	 * @param string $behaviour The submitted behaviour.
	 * @param string $field     The field name, for the message.
	 *
	 * @return TaskValidationException The refusal, listing the vocabulary.
	 */
	private static function behaviourRefusal(string $behaviour, string $field): TaskValidationException {
		return new TaskValidationException(
			message: sprintf(
				"Field '%s' value '%s' is not in the behaviour vocabulary (%s).",
				$field,
				$behaviour,
				implode('|', Task::OUTCOME_BEHAVIOURS)
			)
		);
	}//end behaviourRefusal()

	/**
	 * Parse a date field: DateTime passes, ISO strings parse, junk refuses.
	 *
	 * @param mixed $value The incoming value.
	 * @param string $field The field name, for the refusal message.
	 *
	 * @return DateTime|null The parsed date, or null for absent.
	 *
	 * @throws TaskValidationException When present but unparsable.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-due-at-advises-expires-at-enforces
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function parseDate(mixed $value, string $field): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		$date = $this->dateOf(value: $value);
		if ($date === null) {
			throw new TaskValidationException(
				message: sprintf("Field '%s' does not parse as a date.", $field)
			);
		}

		return $date;
	}//end parseDate()

	/**
	 * A given DateTime, or a string parsed as one; null when neither.
	 *
	 * @param mixed $value The raw value, not null or empty.
	 *
	 * @return DateTime|null The date, or null when it does not parse.
	 */
	private function dateOf(mixed $value): ?DateTime {
		if ($value instanceof DateTime === true) {
			return $value;
		}

		if (is_string($value) === false) {
			return null;
		}

		try {
			return new DateTime($value);
		} catch (Throwable) {
			return null;
		}
	}//end dateOf()

	/**
	 * The checklist must be a typed array of {id, label} items.
	 *
	 * A STRING is refused by name: procest stores JSON-in-a-string today,
	 * which is exactly the unqueryable shape this entity removes.
	 *
	 * @param mixed $value The incoming checklist.
	 *
	 * @return array<int, array<string, mixed>>|null The validated checklist.
	 *
	 * @throws TaskValidationException When it is a string or malformed.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-templated-task-freezes-its-template-at-creation
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function validChecklist(mixed $value): ?array {
		if ($value === null) {
			return null;
		}

		if (is_string($value) === true) {
			throw new TaskValidationException(
				message: 'The checklist must be a typed array of {id, label, description, checked} items, not a string containing JSON.'
			);
		}

		if (is_array($value) === false) {
			throw new TaskValidationException(message: 'The checklist must be a typed array of {id, label, description, checked} items.');
		}

		return array_map(fn (mixed $item): array => $this->checklistItem(item: $item), array_values($value));
	}//end validChecklist()

	/**
	 * One checklist item in its typed shape.
	 *
	 * @param mixed $item The declared item.
	 *
	 * @return array{id: string, label: string, description: mixed, checked: bool} The item.
	 *
	 * @throws TaskValidationException Without an id or a label.
	 */
	private function checklistItem(mixed $item): array {
		if (is_array($item) === false || trim((string)($item['id'] ?? '')) === '' || trim((string)($item['label'] ?? '')) === '') {
			throw new TaskValidationException(message: 'Every checklist item requires an id and a label.');
		}

		return [
			'id' => (string)$item['id'],
			'label' => (string)$item['label'],
			'description' => ($item['description'] ?? null),
			'checked' => (bool)($item['checked'] ?? false),
		];
	}//end checklistItem()

	/**
	 * A trimmed string, or null for absent/empty.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return string|null The string, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function stringOrNull(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		$string = trim((string)$value);
		if ($string === '') {
			return null;
		}

		return $string;
	}//end stringOrNull()

	/**
	 * An integer, or null for absent.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return int|null The integer, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function intOrNull(mixed $value): ?int {
		if ($value === null || $value === '') {
			return null;
		}

		return (int)$value;
	}//end intOrNull()

	/**
	 * An array, or null for absent.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return array<int|string, mixed>|null The array, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()
}//end class
