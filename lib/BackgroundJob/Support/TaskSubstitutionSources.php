<?php

/**
 * OpenRegister task substitution sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCP\BackgroundJob\IJobList;

/**
 * What a task substitution job needs: the tasks and the job list it requeues on.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class TaskSubstitutionSources {
	/**
	 * Bundle the services.
	 *
	 * @param TaskSubstitutionTasks $tasks The task store and the task service.
	 * @param IJobList              $jobs  The job list the follow-up is queued on.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly TaskSubstitutionTasks $tasks,
		public readonly IJobList $jobs,
	) {
	}//end __construct()
}//end class
