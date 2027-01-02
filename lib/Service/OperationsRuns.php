<?php
/**
 * OperationsRuns: the bulk jobs and rule runs the operations console lists.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use DateTime;
use DateTimeInterface;
use JsonSerializable;
use OCA\OpenRegister\BackgroundJob\FlowCalendarWorker;
use OCA\OpenRegister\BackgroundJob\FlowRunWorker;
use OCA\OpenRegister\BackgroundJob\FlowScheduleWorker;
use OCA\OpenRegister\BackgroundJob\FlowTimerWorker;
use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Processes\OperationsRunsInterface;

/**
 * Reads the bulk jobs and the rule-engine runs through the two Processes bags, as rows.
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
 */
class OperationsRuns implements OperationsRunsInterface {

	/**
	 * Constructor.
	 *
	 * @param OperationsConsoleJobs  $jobs  The bulk job table.
	 * @param OperationsConsoleRules $rules The rule run log and its summaries.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OperationsConsoleJobs $jobs,
		private readonly OperationsConsoleRules $rules,
	) {
	}//end __construct()

	/**
	 * How many bulk jobs there are in each state.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function bulkJobCounts(): array {
		return $this->jobs->bulkJobs->countByState();
	}//end bulkJobCounts()

	/**
	 * The bulk jobs, newest first.
	 *
	 * @param string|null $state Only this state, or null.
	 * @param int         $limit How many.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function bulkJobs(?string $state, int $limit): array {
		return self::rows(records: $this->jobs->bulkJobs->findJobs(query: new ListQuery(limit: $limit, offset: 0, filters: ['state' => $state])));
	}//end bulkJobs()

	/**
	 * The rule-engine runs since a moment.
	 *
	 * @param DateTimeInterface $since The start of the window.
	 * @param int               $limit How many.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function ruleRuns(DateTimeInterface $since, int $limit): array {
		return self::rows(records: $this->rules->ruleRuns->findRecent(since: DateTime::createFromInterface($since), limit: $limit));
	}//end ruleRuns()

	/**
	 * The summaries of the rules holding an error.
	 *
	 * @param int $limit How many.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function failingRules(int $limit): array {
		return self::rows(records: $this->rules->ruleSummaries->findHoldingAnError(limit: $limit));
	}//end failingRules()

	/**
	 * Records as they serialise.
	 *
	 * @param iterable<JsonSerializable> $records The records.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(iterable $records): array {
		$rows = [];
		foreach ($records as $record) {
			$rows[] = (array) $record->jsonSerialize();
		}

		return $rows;
	}//end rows()

	/**
	 * The background jobs whose runs these records keep without the job writing a run row itself.
	 *
	 * The bulk job runner's runs are the bulk job rows; the four flow workers' runs are the flow
	 * run history (every claimed run, schedule fire, timer and calendar fire is a flow run row).
	 *
	 * @return array<int, string> The bulk job runner and the flow workers.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function observedJobs(): array {
		return [
			ProcessesJobHandlesInterface::BULK_JOB_RUNNER,
			FlowRunWorker::class,
			FlowScheduleWorker::class,
			FlowTimerWorker::class,
			FlowCalendarWorker::class,
		];
	}//end observedJobs()
}//end class
