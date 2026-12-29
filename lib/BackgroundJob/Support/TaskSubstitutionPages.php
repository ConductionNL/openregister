<?php

/**
 * Reads an absence's open tasks a page at a time, and queues the next page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\TaskSubstitutionJob;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCP\BackgroundJob\IJobList;

/**
 * The paging of TaskSubstitutionJob: one page of a holder's open tasks per
 * run, and a requeue from the last id when the page was full.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-untouched-tasks-return-when-the-absence-ends
 */
final class TaskSubstitutionPages {
	/**
	 * Constructor.
	 *
	 * @param TaskMapperInterface $tasks Pages through a person's open tasks.
	 * @param IJobList            $jobs  Requeues the job with its watermark.
	 */
	public function __construct(
		private readonly TaskMapperInterface $tasks,
		private readonly IJobList $jobs,
	) {
	}//end __construct()

	/**
	 * The holder's open tasks after the watermark, at most one batch.
	 *
	 * @param string $holder The holder's uid.
	 * @param int    $after  The id the page starts after.
	 *
	 * @return array<int, Task> The page.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-untouched-tasks-return-when-the-absence-ends
	 */
	public function read(string $holder, int $after): array {
		return $this->tasks->findOpenAssignedTo(uid: $holder, afterId: $after, limit: TaskSubstitutionJob::BATCH);
	}//end read()

	/**
	 * Queue the next run from the page's last id when the page was full.
	 *
	 * @param array<int, Task>     $page The tasks this run read.
	 * @param array<string, mixed> $args The job arguments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-untouched-tasks-return-when-the-absence-ends
	 */
	public function continueAfter(array $page, array $args): void {
		if (count($page) !== TaskSubstitutionJob::BATCH) {
			return;
		}

		$last = end($page);
		$this->jobs->add(TaskSubstitutionJob::class, array_merge($args, ['after' => (int)$last->getId()]));
	}//end continueAfter()
}//end class
