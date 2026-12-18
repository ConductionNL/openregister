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

/**
 * Runs a background job now and reads or changes its schedule.
 *
 * One role of OperationsJobsServiceInterface: a caller that needs only this role types against it.
 */
interface OperationsJobControlInterface {
	/**
	 * Start a job by hand, once.
	 *
	 * @param string $jobClass The job class, or a maintenance action slug.
	 * @param string $actor    The uid asking for it.
	 *
	 * @return array<string, mixed> The run that was started.
	 *
	 * @throws \OCA\OpenRegister\Exception\JobRunRefusedException When the job is unknown, or already running.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	public function runNow(string $jobClass, string $actor): array;

	/**
	 * One job's schedule, with its last run and its next due time.
	 *
	 * @param string $jobClass The job class.
	 *
	 * @return array<string, mixed> The schedule.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	public function schedule(string $jobClass): array;

	/**
	 * Administer one job's schedule.
	 *
	 * @param string            $jobClass The job class.
	 * @param JobScheduleChange $change   What to change; a null part is left as it is.
	 *
	 * @return array<string, mixed> The schedule now in force.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	public function administerSchedule(string $jobClass, JobScheduleChange $change): array;
}//end interface
