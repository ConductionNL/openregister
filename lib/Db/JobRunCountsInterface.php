<?php

/**
 * JobRunCountsInterface: Counts job runs and lists a job's recent failures.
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

/**
 * Counts job runs and lists a job's recent failures.
 *
 * One role of JobRunMapperInterface: a caller that needs only this role types against it.
 */
interface JobRunCountsInterface {
	/**
	 * How many runs match, under the same narrowing.
	 *
	 * @param string|null   $jobClass Narrow to one job class.
	 * @param string|null   $outcome  Narrow to one JobRun OUTCOME_ constant.
	 * @param DateTime|null $since    Only runs started at or after this moment.
	 * @param DateTime|null $until    Only runs started at or before this moment.
	 *
	 * @return int The number of matching rows.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function countRecent(
		?string $jobClass = null,
		?string $outcome = null,
		?DateTime $since = null,
		?DateTime $until = null,
	): int;

	/**
	 * How many runs match a narrowing.
	 *
	 * @param JobRunFilter $filter The job, outcome and period to narrow to.
	 *
	 * @return int The number of matching rows.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function countMatching(JobRunFilter $filter): int;

	/**
	 * The failed runs of one job inside a period, oldest first.
	 *
	 * The alert names the FIRST failure in the period (REQ-AOC-003), so the
	 * order is ascending here on purpose: a descending read would have to be
	 * reversed by the caller, and a caller that forgets names the newest.
	 *
	 * @param string   $jobClass The job class.
	 * @param DateTime $since    The start of the period.
	 *
	 * @return array<int, JobRun> The failures, oldest first.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-recurring-jobs-schedule-is-administered-and-failures-raise-an-alert-req-aoc-003
	 */
	public function failuresSince(string $jobClass, DateTime $since): array;
}//end interface
