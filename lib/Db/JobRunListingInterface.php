<?php

/**
 * JobRunListingInterface: Lists job runs, page by page, and finds a job's running run.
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

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Lists job runs, page by page, and finds a job's running run.
 *
 * One role of JobRunMapperInterface: a caller that needs only this role types against it.
 */
interface JobRunListingInterface {
	/**
	 * How many rows one run-log read returns unless the caller asks for fewer.
	 *
	 * @var integer
	 */
	public const DEFAULT_LIMIT = 50;

	/**
	 * The most recent runs, narrowed by job, outcome and period.
	 *
	 * @param JobRunFilter|null $filter The job, outcome and period to narrow to; none narrows nothing.
	 * @param int               $limit  How many rows to return, capped at MAX_LIMIT.
	 * @param int               $offset Where to start.
	 *
	 * @return array<int, JobRun> The rows, newest first.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function findRecent(
		?JobRunFilter $filter = null,
		int $limit = self::DEFAULT_LIMIT,
		int $offset = 0,
	): array;

	/**
	 * One page of the most recent runs, narrowed by job, outcome and period.
	 *
	 * @param JobRunFilter $filter The job, outcome and period to narrow to.
	 * @param ListQuery    $query  The page: its limit is capped at MAX_LIMIT, a missing offset reads as zero.
	 *
	 * @return array<int, JobRun> The rows, newest first.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function findPage(JobRunFilter $filter, ListQuery $query): array;

	/**
	 * The run currently holding a job, when one holds it.
	 *
	 * A second run of a job already running is what D-2 refuses, and it can
	 * only be refused by naming the run that holds it, which is this read.
	 *
	 * @param string $jobClass The job class.
	 *
	 * @return JobRun|null The holding run, or null when the job is free.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	public function findRunning(string $jobClass): ?JobRun;
}//end interface
