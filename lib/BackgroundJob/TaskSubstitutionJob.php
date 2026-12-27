<?php

/**
 * Moves an absent person's open tasks to their stand-in when the absence
 * starts, and gives untouched ones back when it ends.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-untouched-tasks-return-when-the-absence-ends
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Service\Task\TaskService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One bounded run of the substitution for one absence (design D-5).
 *
 * Arguments: `mode` (start or end), `uid` (the absent person), `absenceId`,
 * `standIn` (the replacement the absence named) and `after` (the id
 * watermark). At most {@see self::BATCH} tasks per run; when a full page was
 * read the job queues itself again from the last id.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-goes-to-the-stand-in-of-an-absent-assignee
 */
class TaskSubstitutionJob extends QueuedJob {

	/**
	 * Tasks per run (hydra ADR-058).
	 *
	 * @var int
	 */
	public const BATCH = 200;

	/**
	 * An absence began.
	 *
	 * @var string
	 */
	public const MODE_START = 'start';

	/**
	 * An absence ended.
	 *
	 * @var string
	 */
	public const MODE_END = 'end';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory    $time   The clock the job list schedules by.
	 * @param TaskMapperInterface $tasks  Pages through a person's open tasks.
	 * @param TaskService     $tasker Substitutes and returns, audited.
	 * @param IJobList        $jobs   Requeues the job with its watermark.
	 * @param LoggerInterface $logger Where a task that failed is recorded.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-goes-to-the-stand-in-of-an-absent-assignee
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly TaskMapperInterface $tasks,
		private readonly TaskService $tasker,
		private readonly IJobList $jobs,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Run one batch.
	 *
	 * @param mixed $argument The job arguments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-goes-to-the-stand-in-of-an-absent-assignee
	 */
	#[\Override]
	protected function run($argument): void {
		$this->process(argument: $argument);
	}//end run()

	/**
	 * Run one batch: substitute on start, return on end, requeue when more remain.
	 *
	 * @param mixed $argument The job arguments.
	 *
	 * @return int The number of tasks read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-untouched-tasks-return-when-the-absence-ends
	 */
	public function process(mixed $argument): int {
		$args = $this->arguments(argument: $argument);
		if ($args === null || self::holderOf(args: $args) === '') {
			return 0;
		}

		$page = $this->tasks->findOpenAssignedTo(uid: self::holderOf(args: $args), afterId: $args['after'], limit: self::BATCH);
		foreach ($page as $task) {
			$this->one(task: $task, args: $args);
		}

		$this->requeueAfter(args: $args, page: $page);
		return count($page);
	}//end process()

	/**
	 * Whose open tasks a batch reads: on start the absent person's; on end the stand-in's,
	 * keeping those handled for the absent person.
	 *
	 * @param array{mode: string, uid: string, absenceId: string, standIn: string, after: int} $args The job arguments.
	 *
	 * @return string The holder's uid, empty when there is none.
	 */
	private static function holderOf(array $args): string {
		if ($args['mode'] === self::MODE_END) {
			return $args['standIn'];
		}

		return $args['uid'];
	}//end holderOf()

	/**
	 * Requeue the job after the page's last task when the page was full.
	 *
	 * @param array{mode: string, uid: string, absenceId: string, standIn: string, after: int} $args The job arguments.
	 * @param array<int, Task> $page The tasks this batch read.
	 *
	 * @return void
	 */
	private function requeueAfter(array $args, array $page): void {
		if (count($page) === self::BATCH) {
			$last = end($page);
			$this->jobs->add(self::class, array_merge($args, ['after' => (int)$last->getId()]));
		}
	}//end requeueAfter()

	/**
	 * Substitute or return one task; a failure is logged and the rest go on.
	 *
	 * @param Task                                                                         $task The task.
	 * @param array{mode: string, uid: string, absenceId: string, standIn: string, after: int} $args The job arguments.
	 *
	 * @return void
	 */
	private function one(Task $task, array $args): void {
		try {
			$this->substituteOrReturn(task: $task, args: $args);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[TaskSubstitutionJob] A task could not be substituted or returned: ' . $failure->getMessage(),
				['task' => $task->getUuid(), 'mode' => $args['mode'], 'exception' => $failure]
			);
		}
	}//end one()

	/**
	 * On start, substitute the task; on end, return it when it was handled for the absent person.
	 *
	 * @param Task $task The task.
	 * @param array{mode: string, uid: string, absenceId: string, standIn: string, after: int} $args The job arguments.
	 *
	 * @return void
	 */
	private function substituteOrReturn(Task $task, array $args): void {
		if ($args['mode'] === self::MODE_START) {
			$this->tasker->substituteForAbsence(uuid: (string)$task->getUuid());
			return;
		}

		if ($task->getOnBehalfOf() === $args['uid']) {
			$this->tasker->returnFromStandIn(uuid: (string)$task->getUuid(), absenceId: $args['absenceId']);
		}
	}//end substituteOrReturn()

	/**
	 * The arguments, or null when they do not describe an absence.
	 *
	 * @param mixed $argument The raw arguments.
	 *
	 * @return array{mode: string, uid: string, absenceId: string, standIn: string, after: int}|null The arguments.
	 */
	private function arguments(mixed $argument): ?array {
		if (is_array($argument) === false) {
			return null;
		}

		$mode = (string)($argument['mode'] ?? '');
		$uid = trim((string)($argument['uid'] ?? ''));
		if (in_array($mode, [self::MODE_START, self::MODE_END], true) === false || $uid === '') {
			return null;
		}

		return self::withAbsence(argument: $argument, head: ['mode' => $mode, 'uid' => $uid]);
	}//end arguments()

	/**
	 * The validated mode and uid, followed by the absence, the stand-in and the watermark.
	 *
	 * @param array<array-key, mixed>       $argument The raw arguments.
	 * @param array{mode: string, uid: string} $head     The validated mode and uid.
	 *
	 * @return array{mode: string, uid: string, absenceId: string, standIn: string, after: int} The arguments.
	 */
	private static function withAbsence(array $argument, array $head): array {
		return $head + [
			'absenceId' => (string)($argument['absenceId'] ?? ''),
			'standIn' => trim((string)($argument['standIn'] ?? '')),
			'after' => (int)($argument['after'] ?? 0),
		];
	}//end withAbsence()
}//end class
