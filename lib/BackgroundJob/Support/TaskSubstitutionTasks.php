<?php

/**
 * OpenRegister task substitution tasks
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

use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Service\Task\TaskService;

/**
 * The task store and task service a substitution reassigns tasks through.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class TaskSubstitutionTasks {
	/**
	 * Bundle the services.
	 *
	 * @param TaskMapperInterface $tasks  Reads the tasks due for substitution.
	 * @param TaskService         $tasker Reassigns a task.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly TaskMapperInterface $tasks,
		public readonly TaskService $tasker,
	) {
	}//end __construct()
}//end class
