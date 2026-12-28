<?php

/**
 * A task checklist read off boundary data.
 *
 * The checklist must be a typed array of {id, label} items; a string holding JSON is refused by name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-templated-task-freezes-its-template-at-creation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Exception\TaskValidationException;

/**
 * Validates the checklist of a task's boundary data into its typed shape.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-templated-task-freezes-its-template-at-creation
 */
class TaskChecklistShape {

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
	public function validate(mixed $value): ?array {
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

		return array_map(fn (mixed $item): array => $this->item(item: $item), array_values($value));
	}//end validate()

	/**
	 * One checklist item in its typed shape.
	 *
	 * @param mixed $item The declared item.
	 *
	 * @return array{id: string, label: string, description: mixed, checked: bool} The item.
	 *
	 * @throws TaskValidationException Without an id or a label.
	 */
	private function item(mixed $item): array {
		if (is_array($item) === false || trim((string)($item['id'] ?? '')) === '' || trim((string)($item['label'] ?? '')) === '') {
			throw new TaskValidationException(message: 'Every checklist item requires an id and a label.');
		}

		return [
			'id' => (string)$item['id'],
			'label' => (string)$item['label'],
			'description' => ($item['description'] ?? null),
			'checked' => (bool)($item['checked'] ?? false),
		];
	}//end item()
}//end class
