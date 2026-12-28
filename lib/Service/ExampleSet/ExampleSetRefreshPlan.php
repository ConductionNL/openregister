<?php

/**
 * OpenRegister Example Set Refresh Plan
 *
 * Decides, for a refresh of an object the set wrote earlier, which top-level
 * fields are written (they still hold what the set wrote and their declared
 * value moved), which already hold their value, and which are left because
 * somebody edited them since.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * The planning step of ExampleSetChanges::refresh().
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
 */
class ExampleSetRefreshPlan {
	/**
	 * Constructor.
	 *
	 * @param ExampleSetPaths        $paths   Reads values at dot paths.
	 * @param ExampleSetChangeFields $fields  Reads the fields a change touches.
	 * @param ExampleSetWrittenValue $written Compares written values.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetPaths $paths,
		private readonly ExampleSetChangeFields $fields,
		private readonly ExampleSetWrittenValue $written,
	) {
	}//end __construct()

	/**
	 * The change a refresh makes on a declared object: its register and schema, and every field read as a structure.
	 *
	 * @param array<string, mixed> $object The declared object (`register`, `schema`, `jsonFields`).
	 * @param array<string, mixed> $row    The object as stored.
	 *
	 * @return array{register: string, schema: string, jsonFields: array<int, string>}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	public function change(array $object, array $row): array {
		$change = ['register' => (string) $object['register'], 'schema' => (string) $object['schema']];
		$change['jsonFields'] = $this->fields->jsonFields(change: $object);
		$change['jsonFields'] = $this->fields->textFields(change: $change, row: $row);

		return $change;
	}//end change()

	/**
	 * Which fields a refresh writes, and which it leaves because somebody changed them.
	 *
	 * @param array<string, mixed>                                              $row      The object, JSON text decoded.
	 * @param array{values: array<string, mixed>, written: array<string, mixed>} $declared The resolved values and what
	 *                                                                                    the set last wrote, by field.
	 *
	 * @return array{todo: array<string, mixed>, left: array<int, string>}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	public function plan(array $row, array $declared): array {
		$plan = ['same' => [], 'write' => [], 'left' => []];
		foreach ($declared['values'] as $field => $value) {
			$held = $this->paths->atPath(row: $row, path: (string) $field);
			$plan[$this->verdict(held: $held, field: ['name' => $field, 'value' => $value] + $declared)][$field] = $value;
		}

		return ['todo' => $plan['write'], 'left' => array_map('strval', array_keys($plan['left']))];
	}//end plan()

	/**
	 * What a refresh does with one field: nothing (`same`), write it (`write`), or leave somebody's edit (`left`).
	 *
	 * @param array{found: bool, value: mixed} $held  The field as read back.
	 * @param array<string, mixed>             $field The field's `name`, resolved `value` and the set's `written` values.
	 *
	 * @return string
	 */
	private function verdict(array $held, array $field): string {
		if ($held['found'] === true && $this->written->sameAs(stored: $held['value'], value: $field['value']) === true) {
			return 'same';
		}

		if ($this->holdsWritten(held: $held, field: $field) === true) {
			return 'write';
		}

		return 'left';
	}//end verdict()

	/**
	 * Whether a field still holds what the set last wrote into it.
	 *
	 * @param array{found: bool, value: mixed} $held  The field as read back.
	 * @param array<string, mixed>             $field The field's `name` and the set's `written` values.
	 *
	 * @return bool
	 */
	private function holdsWritten(array $held, array $field): bool {
		return $held['found'] === true && array_key_exists($field['name'], $field['written']) === true
			&& $this->written->sameAs(stored: $held['value'], value: $field['written'][$field['name']]) === true;
	}//end holdsWritten()
}//end class
