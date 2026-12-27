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
use OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionSources;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Service\Task\TaskService;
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
	 * Tasks, taken from the constructor bundle.
	 *
	 * @var TaskMapperInterface
	 */
	private readonly TaskMapperInterface $tasks;

	/**
	 * Tasker, taken from the constructor bundle.
	 *
	 * @var TaskService
	 */
	private readonly TaskService $tasker;

	/**
	 * Jobs, taken from the constructor bundle.
	 *
	 * @var IJobList
	 */
	private readonly IJobList $jobs;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime              $runtime The job runtime: scheduler clock and run log.
	 * @param TaskSubstitutionSources $sources The tasks and the job list the follow-up is queued on.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-goes-to-the-stand-in-of-an-absent-assignee
	 */
	public function __construct(
		JobRuntime $runtime,
		TaskSubstitutionSources $sources,
	) {
		$this->tasks = $sources->tasks->tasks;
		$this->tasker = $sources->tasks->tasker;
		$this->jobs = $sources->jobs;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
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
		if ($args === null) {
			return 0;
		}

		$holder = $this->holderOf(args: $args);
		if ($holder === '') {
			return 0;
		}

		$page = $this->tasks->findOpenAssignedTo(uid: $holder, afterId: $args['after'], limit: self::BATCH);
		$this->handlePage(page: $page, args: $args);

		return count($page);
	}//end process()

	/**
	 * Whose open tasks a run reads: on start the absent person's; on end the
	 * stand-in's, keeping those handled for the absent person.
	 *
	 * @param array{mode: string, uid: string, absenceId: string, standIn: string, after: int} $args The job arguments.
	 *
	 * @return string The holder's uid; empty when there is none.
	 */
	private function holderOf(array $args): string {
		if ($args['mode'] === self::MODE_END) {
			return $args['standIn'];
		}

		return $args['uid'];
	}//end holderOf()

	/**
	 * Substitute or return every task of the page, then queue the next run
	 * from the last id when the page was full.
	 *
	 * @param array<int, Task>                                                              $page The tasks this run read.
	 * @param array{mode: string, uid: string, absenceId: string, standIn: string, after: int} $args The job arguments.
	 *
	 * @return void
	 */
	private function handlePage(array $page, array $args): void {
		foreach ($page as $task) {
			$this->one(task: $task, args: $args);
		}

		if (count($page) === self::BATCH) {
			$last = end($page);
			$this->jobs->add(self::class, array_merge($args, ['after' => (int)$last->getId()]));
		}
	}//end handlePage()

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
	 * On start, hand the task to the stand-in; on end, return it when it was handled for the absent person.
	 *
	 * @param Task                                                                         $task The task.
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

		$args = $this->normalised(argument: $argument);
		if (in_array($args['mode'], [self::MODE_START, self::MODE_END], true) === false || $args['uid'] === '') {
			return null;
		}

		return $args;
	}//end arguments()

	/**
	 * The raw arguments read as text and numbers, trimmed where a uid is expected.
	 *
	 * @param array<mixed> $argument The raw arguments.
	 *
	 * @return array{mode: string, uid: string, absenceId: string, standIn: string, after: int} The arguments.
	 */
	private function normalised(array $argument): array {
		return [
			'mode' => (string)($argument['mode'] ?? ''),
			'uid' => trim((string)($argument['uid'] ?? '')),
			'absenceId' => (string)($argument['absenceId'] ?? ''),
			'standIn' => trim((string)($argument['standIn'] ?? '')),
			'after' => (int)($argument['after'] ?? 0),
		];
	}//end normalised()
}//end class
