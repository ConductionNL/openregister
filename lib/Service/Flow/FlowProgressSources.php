<?php

/**
 * The tables a flow progress report reads: runs, steps and tasks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRunProgressWindowInterface;
use OCA\OpenRegister\Db\FlowRunStepMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;

/**
 * The three mappers {@see FlowProgressService} aggregates over, injected as one.
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */
final class FlowProgressSources {

	/**
	 * Constructor.
	 *
	 * @param FlowRunProgressWindowInterface $runs  Run counts by status and completed run starts.
	 * @param FlowRunStepMapperInterface     $steps Node executions and last finishes.
	 * @param TaskMapperInterface            $tasks Open, overdue and finished tasks.
	 */
	public function __construct(
		public readonly FlowRunProgressWindowInterface $runs,
		public readonly FlowRunStepMapperInterface $steps,
		public readonly TaskMapperInterface $tasks,
	) {
	}//end __construct()
}//end class
