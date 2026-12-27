<?php

/**
 * Reads the typed fields of a task payload for TaskBuilder: the dates, the
 * checklist and the optional strings, numbers and arrays, refused by name
 * when malformed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use DateTime;
use OCA\OpenRegister\Exception\TaskValidationException;
use Throwable;

/**
 * The typed values of a task payload.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */
class TaskFieldValues {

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
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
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
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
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
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	public function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()
}//end class
