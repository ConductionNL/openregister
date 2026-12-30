<?php

/**
 * FlowRunProgressWindowInterface: run counts for a flow progress report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;

/**
 * Run counts per status and completed run starts inside a reporting window.
 *
 * A role of {@see FlowRunMapperInterface}, which extends it.
 */
interface FlowRunProgressWindowInterface {

	/**
	 * Per flow, how many of its runs created in the window ended in each status.
	 *
	 * @param array<int, string> $flowIds The flows to count.
	 * @param FlowRunWindow      $window  Count only this organisation's runs created in this window.
	 *
	 * @return array<string, array<string, int>> Run counts by status, keyed by flow id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	public function countByStatusInWindow(array $flowIds, FlowRunWindow $window): array;

	/**
	 * When each completed run of the window was created, by run uuid.
	 *
	 * @param string        $flowId The flow.
	 * @param FlowRunWindow $window Count only this organisation's runs created in this window.
	 *
	 * @return array<string, DateTime> Creation moment keyed by run uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
	 */
	public function completedRunStartsInWindow(string $flowId, FlowRunWindow $window): array;
}//end interface
