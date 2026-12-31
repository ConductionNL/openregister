<?php

/**
 * OpenRegister Example Set Task Field Checks
 *
 * The checks on a filled example-set task that need nothing but the task itself
 * and the set's own accounts: the fields it may carry, its title and object, the
 * people it names, an external task's party, its dates and its checklist.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Support\NameList;

/**
 * Says why a filled task cannot be written, for the checks that read only the
 * task and the set's accounts. ExampleSetTasks asks the engine's own checks (the
 * state it maps) between the two groups, so the first reason a set sees stays the same.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
 */
class ExampleSetTaskFieldChecks {
	/**
	 * The task fields a fragment may set, as a list of names in a JSON file beside
	 * this class. Everything else a task carries comes from the engine's own defaults.
	 *
	 * @var string
	 */
	private const FIELDS_FILE = __DIR__ . '/example-set-task-fields.json';

	/**
	 * Why the task's fields, people or external party cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data  The filled task fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return array<int, string> The reasons, in the order they are asked; '' where a check passes.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-tasks-on-its-objects
	 */
	public function shapeReasons(array $data, array $users): array {
		return [
			$this->fieldsRefusal(data: $data),
			$this->peopleRefusal(data: $data, users: $users),
			ExampleSetExternalTask::refusal(data: $data),
		];
	}//end shapeReasons()

	/**
	 * Why the task's dates or checklist cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data The filled task fields.
	 * @param int                  $now  The current Unix time.
	 *
	 * @return array<int, string> The reasons, in the order they are asked; '' where a check passes.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-task-may-carry-the-moment-it-was-created
	 */
	public function timingReasons(array $data, int $now): array {
		return [
			ExampleSetTaskDates::refusal(data: $data, now: $now),
			(new ExampleSetTaskChecklist())->refusal(data: $data),
		];
	}//end timingReasons()

	/**
	 * A field outside FIELDS, or a missing title or object.
	 *
	 * @param array<string, mixed> $data The filled task fields.
	 *
	 * @return string
	 */
	private function fieldsRefusal(array $data): string {
		$unknown = array_diff(array_keys($data), NameList::read(file: self::FIELDS_FILE));
		if ($unknown !== []) {
			return 'field "'.implode('", "', $unknown).'" is not a task field a set may write';
		}

		return $this->neededRefusal(data: $data);
	}//end fieldsRefusal()

	/**
	 * Why a task lacks its title or the object it is on, or ''.
	 *
	 * @param array<string, mixed> $data The filled task fields.
	 *
	 * @return string
	 */
	private function neededRefusal(array $data): string {
		if (is_string($data['title'] ?? null) === false || trim($data['title']) === '') {
			return 'a task needs a title';
		}

		if (is_string($data['objectUuid'] ?? null) === false || trim($data['objectUuid']) === '') {
			return 'a task needs the object it is on (objectUuid)';
		}

		return '';
	}//end neededRefusal()

	/**
	 * An assignee, completer or requester that is not one of the set's own accounts.
	 *
	 * @param array<string, mixed> $data  The filled task fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-a-task-its-requester-and-expiry
	 */
	private function peopleRefusal(array $data, array $users): string {
		$fields = ['assignee', 'completedBy', 'requester', 'claimedBy'];
		if (ExampleSetExternalTask::isExternal(data: $data) === true) {
			// A party is checked by ExampleSetExternalTask::refusal(), never against the set's accounts.
			$fields = ['completedBy', 'requester', 'claimedBy'];
		}

		foreach ($fields as $field) {
			$uid = (string) ($data[$field] ?? '');
			if ($uid !== '' && in_array($uid, $users, true) === false) {
				return $field.' "'.$uid.'" is not an account the set creates or adopts';
			}
		}

		return '';
	}//end peopleRefusal()
}//end class
