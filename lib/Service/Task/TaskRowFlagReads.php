<?php

/**
 * Reads the derived flags of inbox rows: which blockers are open and whether an assignee is away.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads what an inbox row derives: due fields, blocked and absence flags, and the form a row presents; an absent source leaves a flag neutral.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
 */
final class TaskRowFlagReads {
	/**
	 * Absences read in this request, by user id.
	 *
	 * @var array<string, array{id: string, start: string, end: string, replacement: string|null}|null>
	 */
	private array $absences = [];

	/**
	 * The ONE overdue derivation: a pure function of a task and a clock, so it is built here, not injected.
	 *
	 * @var TaskTemporalProjection
	 */
	private readonly TaskTemporalProjection $temporal;

	/**
	 * Constructor.
	 *
	 * @param TaskInboxRowFlags $flags  The flag sources.
	 * @param LoggerInterface   $logger Failure reporting.
	 */
	public function __construct(
		private readonly TaskInboxRowFlags $flags,
		private readonly LoggerInterface $logger,
	) {
		$this->temporal = new TaskTemporalProjection();
	}//end __construct()

	/**
	 * Whether a user assignee is away, and until when, so a requester sees
	 * work that waits on somebody absent (design D-6). Asked once per person
	 * per request.
	 *
	 * @param TaskInterface $task The task.
	 *
	 * @return array{assigneeAbsent?: bool, absentUntil?: string|null} The fields, none without a substitution service.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-goes-to-the-stand-in-of-an-absent-assignee
	 */
	public function absenceFields(TaskInterface $task): array {
		if ($this->flags->substitution === null) {
			return [];
		}

		$assignee = trim((string)$task->getAssignee());
		if ((string)$task->getPerformerType() !== TaskInterface::PERFORMER_USER || $assignee === '') {
			return ['assigneeAbsent' => false, 'absentUntil' => null];
		}

		$absence = $this->absenceOf(assignee: $assignee);

		return [
			'assigneeAbsent' => ($absence !== null),
			'absentUntil' => $absence['end'] ?? null,
		];
	}//end absenceFields()

	/**
	 * An assignee's current absence, read once per assignee per service instance.
	 *
	 * @param string $assignee The assignee's uid; substitution is configured.
	 *
	 * @return array<string, mixed>|null
	 */
	private function absenceOf(string $assignee): ?array {
		if (array_key_exists($assignee, $this->absences) === false) {
			$this->absences[$assignee] = $this->flags->substitution->absenceOf(uid: $assignee);
		}

		return $this->absences[$assignee];
	}//end absenceOf()

	/**
	 * Which blockers of these tasks are still open, in ONE lookup.
	 *
	 * Never throws: a failed lookup reads as "not blocked", logged at debug,
	 * because the inbox does not fail over a derived flag.
	 *
	 * @param array<int, TaskInterface> $tasks The page.
	 *
	 * @return array<int, string> The open blocker uuids.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function openBlockers(array $tasks): array {
		$uuids = self::blockerUuids(tasks: $tasks);
		if ($uuids === [] || $this->flags->blockers === null) {
			return [];
		}

		try {
			return $this->flags->blockers->openBlockerUuids(uuids: array_values(array_unique($uuids)));
		} catch (Throwable $failure) {
			$this->logger->debug('[TaskInboxService] Could not read blocker state: ' . $failure->getMessage());

			return [];
		}
	}//end openBlockers()

	/**
	 * The uuids the tasks are blocked by, in task order, blanks left out.
	 *
	 * @param array<int, TaskInterface> $tasks The tasks.
	 *
	 * @return array<int, string> The blocker uuids.
	 */
	private static function blockerUuids(array $tasks): array {
		$uuids = [];
		foreach ($tasks as $task) {
			$blockedBy = (string)$task->getBlockedBy();
			if ($blockedBy !== '') {
				$uuids[] = $blockedBy;
			}
		}

		return $uuids;
	}//end blockerUuids()

	/**
	 * The form a task presents, as its row carries it; empty without a resolver or when it fails.
	 *
	 * @param TaskInterface                  $task  The task.
	 * @param TaskFormResolverInterface|null $forms The resolver, or null.
	 *
	 * @return array<string, mixed> The `form`, `requireChecklist` and `behaviours` keys, or none.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-rendered-form-carries-the-declarations-required-flags-and-order
	 */
	public function formSurface(TaskInterface $task, ?TaskFormResolverInterface $forms): array {
		if ($forms === null) {
			return [];
		}

		try {
			return $forms->describe(task: $task);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[TaskInboxService] Task form not described for the list row',
				context: ['task' => (string)$task->getUuid(), 'error' => $e->getMessage()]
			);
			return [];
		}
	}//end formSurface()

	/**
	 * The due fields of a row. Derived, never stored: the projection is
	 * attached to the ROW, and the row alone.
	 *
	 * @param TaskInterface $task The task.
	 * @param \DateTimeInterface $now The moment to derive them at.
	 *
	 * @return array{overdue: mixed, daysUntilDue: mixed, daysOverdue: mixed} The fields.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function dueFields(TaskInterface $task, \DateTimeInterface $now): array {
		$projection = $this->temporal->project(task: $task, now: $now);

		return [
			'overdue' => $projection['overdue'],
			'daysUntilDue' => $projection['daysUntilDue'],
			'daysOverdue' => $projection['daysOverdue'],
		];
	}//end dueFields()

	/**
	 * The moment a listing is judged at.
	 *
	 * @return \DateTimeInterface The clock reading.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function now(): \DateTimeInterface {
		return $this->temporal->now();
	}//end now()
}//end class
