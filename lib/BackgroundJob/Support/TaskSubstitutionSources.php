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

use OCA\OpenRegister\Service\Task\TaskService;

/**
 * What a task substitution run works with: the pages of a person's open tasks and the task service.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class TaskSubstitutionSources {
	/**
	 * Bundle the services.
	 *
	 * @param TaskSubstitutionPages $pages  Reads a page of a person's open tasks and requeues the job with its watermark.
	 * @param TaskService           $tasker Substitutes and returns, audited.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly TaskSubstitutionPages $pages,
		public readonly TaskService $tasker,
	) {
	}//end __construct()
}//end class
