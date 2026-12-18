<?php

/**
 * The run history, run now and the schedule of the app's jobs, as the operations console reads and changes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use OCA\OpenRegister\Db\JobRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Lists background job runs and the alerts on them.
 *
 * One role of OperationsJobsServiceInterface: a caller that needs only this role types against it.
 */
interface OperationsJobRunsInterface {
	/**
	 * The run history, filtered by job, outcome and period.
	 *
	 * @param JobRunFilter $filter The job, outcome and period to narrow to.
	 * @param ListQuery    $page   How many rows to return, and where to start.
	 *
	 * @return array<string, mixed> The rows, and how many there are.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function runs(
		JobRunFilter $filter = new JobRunFilter(),
		ListQuery $page = new ListQuery(limit: JobRunMapperInterface::DEFAULT_LIMIT, offset: 0),
	): array;

	/**
	 * Every job currently over the failure threshold.
	 *
	 * @param array<int, string> $jobClasses The jobs to look at.
	 *
	 * @return array<string, mixed> The alerts, and the threshold in force.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	public function alerts(array $jobClasses): array;
}//end interface
