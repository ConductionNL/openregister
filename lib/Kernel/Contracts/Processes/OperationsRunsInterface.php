<?php
/**
 * OperationsRunsInterface: the bulk jobs and rule runs the operations console lists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use DateTimeInterface;

/**
 * Bulk jobs and rule-engine runs, for the operations console above Processes.
 *
 * Rows are given as each record serialises today (`jsonSerialize()`).
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
 */
interface OperationsRunsInterface {


	/**
	 * How many bulk jobs there are in each state.
	 *
	 * @return array<string, int> The count per state.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function bulkJobCounts(): array;

	/**
	 * The bulk jobs, newest first, narrowed to one state when given.
	 *
	 * @param string|null $state Only jobs in this state, or null for every state.
	 * @param int         $limit How many jobs to return.
	 *
	 * @return array<int, array<string, mixed>> The jobs.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function bulkJobs(?string $state, int $limit): array;

	/**
	 * The rule-engine runs since a moment, newest first, across every rule.
	 *
	 * @param DateTimeInterface $since The start of the window.
	 * @param int               $limit How many runs to return.
	 *
	 * @return array<int, array<string, mixed>> The runs.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function ruleRuns(DateTimeInterface $since, int $limit): array;

	/**
	 * The background jobs whose runs these records keep without the job writing a run row itself: the bulk job
	 * runner, whose runs are the bulk job rows. Class names as they stand on the job list.
	 *
	 * @return array<int, string> The job class names.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function observedJobs(): array;

	/**
	 * The run summaries of the rules whose last evaluation holds an error.
	 *
	 * @param int $limit How many rules to return.
	 *
	 * @return array<int, array<string, mixed>> The summaries.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	public function failingRules(int $limit): array;
}//end interface
