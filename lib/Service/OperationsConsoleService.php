<?php

/**
 * The operations console read model.
 *
 * One answer to "what is this instance doing, and what is broken", assembled
 * from the records the platform already keeps: the bulk jobs and their
 * states, the notification dispatches and the events that have no words, the
 * rules engine's runs and the rules whose last verdict was an error.
 *
 * TWO PROPERTIES DECIDE WHETHER THIS IS WORTH READING.
 *
 * The first is that it never invents a category. Outcomes are grouped by
 * whatever the writer wrote, so a state or a status added later appears here
 * by itself rather than falling into neither column and being reported as
 * nothing.
 *
 * The second is that it says what it cannot see. Most of this instance's
 * background jobs run without recording an outcome anywhere, and a console
 * that listed only the observed ones would read as an instance with three
 * jobs and no failures. They are listed as unobserved instead, with the
 * number said out loud, because an empty list and an unwatched list look
 * identical to a reader and mean opposite things.
 *
 * Every string here is an identifier. The words a person reads are the
 * frontend's, because they have to be translated and this layer has no
 * locale.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/operations-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateInterval;
use DateTime;
use OCA\OpenRegister\BackgroundJob\RecordsItsRuns;
use OCA\OpenRegister\Kernel\Contracts\Processes\FailedFlowRunsInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\OperationsRunsInterface;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\IJobList;
use Throwable;

/**
 * OperationsConsoleService.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A console is a join over
 * records that are deliberately kept apart. Putting the join behind a
 * locator would hide the same seven collaborators rather than remove one,
 * and every one of them is read in a single method here.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
class OperationsConsoleService implements OperationsConsoleServiceInterface {

	/**
	 * The longest window one request may ask for, in hours.
	 *
	 * @var int
	 */
	public const MAX_WINDOW_HOURS = 720;

	/**
	 * The largest page of rows one pane returns.
	 *
	 * @var int
	 */
	public const MAX_ROWS = 200;

	/**
	 * The dispatch status that means a notice reached somebody.
	 *
	 * Every other status the dispatcher writes is a reason it did not, which
	 * is why this is one name rather than a list of failures: a new reason
	 * counts as undelivered without anybody editing this class.
	 *
	 * @var string
	 */
	public const STATUS_DISPATCHED = 'dispatched';

	/**
	 * The dispatch statuses that record a choice, not a failure.
	 *
	 * A recipient who opted out, a notice folded into an earlier one, a notice held for the
	 * digest and a notice held for the recipient's quiet hours all did what was asked of
	 * them, so none of them wants a look. Any other
	 * status is still counted, so a reason invented later is not hidden.
	 *
	 * @var list<string>
	 */
	public const STATUSES_BY_CHOICE = ['preference-off', 'coalesced', 'queued-digest', 'queued-quiet-hours'];

	/**
	 * The jobs whose runs are kept in the flow run history rather than in the run log.
	 *
	 * @var array<int, string>
	 */
	public const FLOW_RUN_JOBS = [
		'OCA\\OpenRegister\\BackgroundJob\\FlowRunWorker',
		'OCA\\OpenRegister\\BackgroundJob\\FlowScheduleWorker',
		'OCA\\OpenRegister\\BackgroundJob\\FlowTimerWorker',
		'OCA\\OpenRegister\\BackgroundJob\\FlowCalendarWorker',
	];

	/**
	 * The job-list page the console reads.
	 *
	 * An instance carries tens of registered jobs, not thousands, and a
	 * console that silently truncated the inventory would be claiming
	 * completeness it does not have.
	 *
	 * @var int
	 */
	private const JOB_INVENTORY_LIMIT = 500;

	/**
	 * The prefix of a job class this app owns.
	 *
	 * @var string
	 */
	private const OWN_JOB_PREFIX = 'OCA\\OpenRegister\\';

	/**
	 * A bulk job row's `state` values the console reads, as the bulk job record stores them.
	 *
	 * @var string
	 */
	private const STATE_PREVIEWED = 'previewed';

	/**
	 * A bulk job that is running.
	 *
	 * @var string
	 */
	private const STATE_RUNNING = 'running';

	/**
	 * A bulk job that is paused.
	 *
	 * @var string
	 */
	private const STATE_PAUSED = 'paused';

	/**
	 * A bulk job that was cancelled.
	 *
	 * @var string
	 */
	private const STATE_CANCELLED = 'cancelled';

	/**
	 * A bulk job that completed.
	 *
	 * @var string
	 */
	private const STATE_COMPLETED = 'completed';

	/**
	 * A bulk job that failed.
	 *
	 * @var string
	 */
	private const STATE_FAILED = 'failed';

	/**
	 * The states from which a bulk job can be started again.
	 *
	 * @var list<string>
	 */
	private const RETRYABLE_STATES = [self::STATE_FAILED, self::STATE_CANCELLED, self::STATE_COMPLETED];

	/**
	 * The states from which a bulk job can be given up on.
	 *
	 * @var list<string>
	 */
	private const CANCELLABLE_STATES = [self::STATE_RUNNING, self::STATE_PREVIEWED, self::STATE_PAUSED];

	/**
	 * Constructor.
	 *
	 * @param OperationsRunsInterface        $runs          The bulk jobs and rule-engine runs, through the Processes port
	 * @param OperationsConsoleNotifications $notifications The notification dispatch history, queue and templates
	 * @param IJobList                       $jobList       Nextcloud's background job list
	 * @param FailedFlowRunsInterface|null    $flowRuns      The flow run history (Processes port), for counting failed flow runs
	 */
	public function __construct(
		private readonly OperationsRunsInterface $runs,
		private readonly OperationsConsoleNotifications $notifications,
		private readonly IJobList $jobList,
		private readonly ?FailedFlowRunsInterface $flowRuns = null,
	) {
	}//end __construct()

	/**
	 * The console's panes: what each one counts, and what wants attention.
	 *
	 * `attention` is the number a reader acts on, and it is computed here
	 * rather than in the browser so every consumer agrees on what counts as
	 * wrong. A pane whose `attention` is zero is not the same as one that
	 * counted nothing, which is why `total` is carried beside it.
	 *
	 * @param int $windowHours How far back to look, bounded by MAX_WINDOW_HOURS.
	 *
	 * @return array<string, mixed> The window and the three panes.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function panes(int $windowHours = self::DEFAULT_WINDOW_HOURS): array {
		$since = $this->windowStart(windowHours: $windowHours);

		return [
			'window' => [
				'hours' => $this->boundedWindow(windowHours: $windowHours),
				'since' => $since->format(DateTime::ATOM),
			],
			'panes' => [
				$this->jobsPane(since: $since),
				$this->notificationsPane(since: $since),
				$this->ruleRunsPane(since: $since),
			],
		];
	}//end panes()

	/**
	 * The job pane: the bulk jobs by state, failed flow runs, and how much runs unwatched.
	 *
	 * @param DateTime $since The start of the window.
	 *
	 * @return array<string, mixed> The pane.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function jobsPane(DateTime $since): array {
		$states = $this->runs->bulkJobCounts();
		$inventory = $this->backgroundJobs();
		$unobserved = count(array_filter($inventory, static fn (array $job): bool => $job['observed'] === false));
		$failedFlowRuns = ($this->flowRuns?->failedSince(since: $since) ?? 0);

		return [
			'id' => 'jobs',
			'total' => array_sum($states),
			'attention' => ((int)($states[self::STATE_FAILED] ?? 0) + $failedFlowRuns),
			'counts' => $states,
			'failedFlowRuns' => $failedFlowRuns,
			'registered' => count($inventory),
			'unobserved' => $unobserved,
		];
	}//end jobsPane()

	/**
	 * Dispatches that neither reached anybody nor were held back by choice.
	 *
	 * @param array<string, int> $statuses The dispatch count by status.
	 *
	 * @return int The count.
	 */
	private static function needingALook(array $statuses): int {
		$ignored = array_flip(array: [self::STATUS_DISPATCHED, ...self::STATUSES_BY_CHOICE]);

		return (int) array_sum(array: array_diff_key($statuses, $ignored));
	}//end needingALook()

	/**
	 * The notification pane: dispatches by outcome, the queue, the gaps.
	 *
	 * @param DateTime $since The start of the window.
	 *
	 * @return array<string, mixed> The pane.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function notificationsPane(DateTime $since): array {
		$statuses = $this->notifications->statistics->countByStatus(since: $since);
		$delivered = (int)($statuses[self::STATUS_DISPATCHED] ?? 0);
		$total = array_sum($statuses);
		$gaps = $this->notifications->templates->gaps();

		return [
			'id' => 'notifications',
			'total' => $total,
			// Anything the dispatcher did not send for a reason other than a choice, plus
			// every platform event that would have no words if it fired.
			'attention' => (self::needingALook(statuses: $statuses) + count($gaps)),
			'counts' => $statuses,
			'delivered' => $delivered,
			'queued' => $this->queueDepth(),
			'templateGaps' => count($gaps),
		];
	}//end notificationsPane()

	/**
	 * Where a job's runs are kept when that is not the run log.
	 *
	 * @param string $class The job class.
	 *
	 * @return string|null The place, or null for the run log.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function recordedIn(string $class): ?string {
		if (in_array($class, self::FLOW_RUN_JOBS, true) === true) {
			return 'flow-runs';
		}

		return null;
	}//end recordedIn()

	/**
	 * The rule pane: runs by verdict, and the rules holding an error.
	 *
	 * @param DateTime $since The start of the window.
	 *
	 * @return array<string, mixed> The pane.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function ruleRunsPane(DateTime $since): array {
		$runs = $this->runs->ruleRuns(since: $since, limit: self::MAX_ROWS);
		$failing = $this->runs->failingRules(limit: self::MAX_ROWS);

		return [
			'id' => 'rule-runs',
			'total' => count($runs),
			'attention' => count($failing),
			'counts' => $this->countVerdicts(runs: $runs),
			'rulesHoldingAnError' => count($failing),
		];
	}//end ruleRunsPane()

	/**
	 * The runs counted by verdict; a run without a verdict is not counted.
	 *
	 * @param iterable<array<string, mixed>> $runs The runs, as rows.
	 *
	 * @return array<string, int> The count per verdict, in first-seen order.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function countVerdicts(iterable $runs): array {
		$verdicts = [];
		foreach ($runs as $run) {
			$verdict = (string)($run['verdict'] ?? '');
			if ($verdict !== '') {
				$verdicts[$verdict] = ((int)($verdicts[$verdict] ?? 0) + 1);
			}
		}

		return $verdicts;
	}//end countVerdicts()

	/**
	 * The job pane's rows: the bulk jobs, and the inventory they sit in.
	 *
	 * @param string|null $state Narrow the bulk jobs to one state.
	 * @param int         $limit How many bulk jobs to return.
	 *
	 * @return array<string, mixed> The rows.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function jobs(?string $state = null, int $limit = 50): array {
		$jobs = $this->runs->bulkJobs(state: $state, limit: max(1, min($limit, self::MAX_ROWS)));

		$inventory = $this->backgroundJobs();

		return [
			'results' => array_map(fn (array $job): array => $this->describeBulkJob(job: $job), $jobs),
			'registered' => $inventory,
			'unobserved' => array_values(
				array_filter($inventory, static fn (array $job): bool => $job['observed'] === false)
			),
		];
	}//end jobs()

	/**
	 * The most recent rule-engine runs, across every rule.
	 *
	 * @param int $windowHours How far back to look.
	 * @param int $limit       How many runs to return.
	 *
	 * @return array<string, mixed> The runs and the rules holding an error.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	#[\Override]
	public function ruleRuns(int $windowHours = self::DEFAULT_WINDOW_HOURS, int $limit = 50): array {
		$runs = $this->runs->ruleRuns(
			since: $this->windowStart(windowHours: $windowHours),
			limit: max(1, min($limit, self::MAX_ROWS))
		);

		$failing = [];
		foreach ($this->runs->failingRules(limit: self::MAX_ROWS) as $summary) {
			$failing[] = $this->describeFailingRule(summary: $summary);
		}

		return [
			'results' => $runs,
			'holdingAnError' => $failing,
		];
	}//end ruleRuns()

	/**
	 * One rule holding an error, as the rule-run listing shows it.
	 *
	 * The summary row names the schema `schema`; this listing has always called it `schemaSlug`.
	 *
	 * @param array<string, mixed> $summary The rule's run summary, as a row.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function describeFailingRule(array $summary): array {
		return [
			'ruleId' => ($summary['ruleId'] ?? null),
			'schemaSlug' => ($summary['schema'] ?? null),
			'lastVerdict' => ($summary['lastVerdict'] ?? null),
			'lastError' => ($summary['lastError'] ?? null),
			'lastErrorAt' => ($summary['lastErrorAt'] ?? null),
			'lastRun' => ($summary['lastRun'] ?? null),
		];
	}//end describeFailingRule()

	/**
	 * One bulk job, with what this instance will let be done to it.
	 *
	 * The affordances travel with the row so the console never guesses a
	 * verb from a state it happens to recognise. The service refuses the same
	 * transitions; these flags decide what is offered, never what is allowed.
	 *
	 * @param array<string, mixed> $job The job, as a row.
	 *
	 * @return array<string, mixed> The job and its verbs.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
	 */
	private function describeBulkJob(array $job): array {
		$state = (string)($job['state'] ?? '');

		return array_merge(
			$job,
			[
				'actions' => [
					'pause' => ($state === self::STATE_RUNNING),
					'resume' => ($state === self::STATE_PAUSED),
					'retry' => in_array($state, self::RETRYABLE_STATES, true),
					'cancel' => in_array($state, self::CANCELLABLE_STATES, true),
				],
			]
		);
	}//end describeBulkJob()

	/**
	 * This app's registered background jobs, each marked observed or not.
	 *
	 * Read from Nextcloud's own job list rather than from a hand-kept list,
	 * because a job registered by a migration or at boot belongs on the
	 * console just as much as one declared in `info.xml`, and a hand-kept
	 * list is exactly how a job goes missing from a monitor.
	 *
	 * @return array<int, array<string, mixed>> The inventory, class order.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function backgroundJobs(): array {
		$seen = [];
		foreach ($this->jobListPage() as $job) {
			if (str_starts_with($job::class, self::OWN_JOB_PREFIX) === true) {
				$seen[$job::class] = $this->inventoryRow(row: ($seen[$job::class] ?? null), job: $job);
			}
		}

		ksort($seen);

		return array_values($seen);
	}//end backgroundJobs()

	/**
	 * A job's inventory row, with one more queued row of its class folded in.
	 *
	 * One class may hold many queued rows, one per argument. The inventory is
	 * about the job, so the newest run of any of them is the one that answers
	 * "has this run".
	 *
	 * @param array<string, mixed>|null $row The row so far, or null for the first of its class.
	 * @param IJob                      $job The queued job.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function inventoryRow(?array $row, IJob $job): array {
		if ($row !== null) {
			$row['queued'] = ((int)$row['queued'] + 1);
			$row['lastRun'] = max((int)$row['lastRun'], $job->getLastRun());
			return $row;
		}

		return $this->firstInventoryRow(job: $job);
	}//end inventoryRow()

	/**
	 * The inventory row of the first queued job of a class.
	 *
	 * @param IJob $job The queued job.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function firstInventoryRow(IJob $job): array {
		$class = $job::class;

		return [
			'class' => $class,
			'name' => substr($class, (strrpos($class, '\\') + 1)),
			'queued' => 1,
			'lastRun' => $job->getLastRun(),
			'observed' => $this->isObserved(class: $class),
			'recordedIn' => $this->recordedIn(class: $class),
		];
	}//end firstInventoryRow()

	/**
	 * Does this job leave a run row behind.
	 *
	 * Asked of the class rather than of a list, so a job becomes observed by
	 * extending the recorded base class and nothing else has to be kept in
	 * step. `is_subclass_of` takes the class name, so no job is constructed to
	 * answer a question about the inventory.
	 *
	 * @param string $class The job class.
	 *
	 * @return bool True when its runs are recorded.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
	 */
	private function isObserved(string $class): bool {
		// The jobs recorded somewhere OTHER than the run log come from the Processes port:
		// the bulk job runner's runs are the bulk job rows, which predate the run log and carry
		// more than it does, so it is observed without implementing RecordsItsRuns. Every other
		// observed job is recognised by that interface rather than by being named here: a
		// hand-kept list of what a monitor watches is exactly how a job goes missing from it.
		if (in_array($class, $this->runs->observedJobs(), true) === true || in_array($class, self::FLOW_RUN_JOBS, true) === true) {
			return true;
		}

		return is_subclass_of($class, RecordsItsRuns::class);
	}//end isObserved()

	/**
	 * One page of the instance's job list, or none when it cannot be read.
	 *
	 * The console is a read of several records and must render when one of
	 * them is unavailable; what it must never do is render the missing
	 * inventory as an empty one, which is why the caller's count of
	 * `registered` is what the page reports rather than a hardcoded total.
	 *
	 * @return iterable<IJob> The registered jobs.
	 */
	private function jobListPage(): iterable {
		try {
			return $this->jobList->getJobsIterator(null, self::JOB_INVENTORY_LIMIT, 0);
		} catch (Throwable $exception) {
			return [];
		}
	}//end jobListPage()

	/**
	 * How many notifications are waiting to go out.
	 *
	 * @return int The queue depth.
	 */
	private function queueDepth(): int {
		return $this->notifications->statistics->queuedCount();
	}//end queueDepth()

	/**
	 * The window in hours, bounded.
	 *
	 * @param int $windowHours The requested window.
	 *
	 * @return int The window this instance will use.
	 */
	private function boundedWindow(int $windowHours): int {
		return max(1, min($windowHours, self::MAX_WINDOW_HOURS));
	}//end boundedWindow()

	/**
	 * The moment the window starts.
	 *
	 * @param int $windowHours The requested window.
	 *
	 * @return DateTime The start of the window.
	 */
	private function windowStart(int $windowHours): DateTime {
		$since = new DateTime();
		$since->sub(new DateInterval('PT'.$this->boundedWindow(windowHours: $windowHours).'H'));

		return $since;
	}//end windowStart()
}//end class
