<?php

/**
 * ObjectTaskReader: the published read of the tasks on one object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectTaskReaderInterface;
use OCA\OpenRegister\Contract\ObjectTaskFields;
use OCA\OpenRegister\Contract\ObjectTaskRecord;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;

/**
 * Reads an object's tasks from the task store and hands them out as records.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
 */
class ObjectTaskReader implements ObjectTaskReaderInterface {

	/**
	 * Constructor.
	 *
	 * @param TaskMapperInterface $tasks The task store.
	 */
	public function __construct(
		private readonly TaskMapperInterface $tasks
	) {
	}//end __construct()

	/**
	 * The tasks on an object, open and finished, oldest first.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int,ObjectTaskRecord> The tasks.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
	 */
	#[\Override]
	public function tasksOnObject(string $objectUuid): array {
		if (trim($objectUuid) === '') {
			return [];
		}

		return array_map(
			fn (Task $task): ObjectTaskRecord => self::record(task: $task),
			$this->tasks->findByObjectUuid(objectUuid: $objectUuid)
		);
	}//end tasksOnObject()

	/**
	 * One task as a record.
	 *
	 * @param Task $task The task.
	 *
	 * @return ObjectTaskRecord
	 */
	private static function record(Task $task): ObjectTaskRecord {
		$fields = new ObjectTaskFields();
		$fields->uuid           = (string) $task->getUuid();
		$fields->title          = (string) $task->getTitle();
		$fields->workflowStepId = $task->getWorkflowStepId();
		$fields->state          = (string) $task->getState();
		$fields->isTerminal     = $task->getIsTerminal() === true;
		$fields->assignee       = $task->getAssignee();
		$fields->createdAt      = self::moment(value: $task->getCreated());
		$fields->kind           = $task->getKind();
		$fields->dueAt          = self::moment(value: $task->getDueAt());
		$fields->metadata       = ($task->getMetadata() ?? []);
		self::decision(task: $task, fields: $fields);

		return new ObjectTaskRecord(fields: $fields);
	}//end record()

	/**
	 * Copy who finished a task, how and when, and on whose behalf, into its fields.
	 *
	 * @param Task             $task   The task.
	 * @param ObjectTaskFields $fields The fields being filled.
	 *
	 * @return void
	 */
	private static function decision(Task $task, ObjectTaskFields $fields): void {
		$fields->outcome    = $task->getOutcome();
		$fields->decidedBy  = $task->getCompletedBy();
		$fields->onBehalfOf = $task->getOnBehalfOf();
		$fields->mandate    = $task->getMandate();
		$fields->decidedAt  = self::moment(value: $task->getCompletedAt());
	}//end decision()

	/**
	 * An immutable copy of a stored moment.
	 *
	 * @param DateTimeInterface|null $value The stored moment.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function moment(?DateTimeInterface $value): ?DateTimeImmutable {
		if ($value === null) {
			return null;
		}

		return DateTimeImmutable::createFromInterface($value);
	}//end moment()
}//end class
