<?php

/**
 * Re-project the timers a changed calendar governs — off the write (ADR-078).
 *
 * 🔑 THE LISTENER ONLY QUEUES (D-2). Recomputing can touch thousands of timers,
 * and doing it inline would make an administrator's Save on a calendar page
 * wait for every deadline in the instance. This job does the work, in batches,
 * with the pair (slug, object version) as its idempotency key.
 *
 * 🔴 IT IS A QUEUED JOB, NOT A TIMED ONE. A timed sweep would have to ask "has
 * any calendar changed since last time", which is the question nothing could
 * answer — that is the row's own finding, "there is no single place a calendar
 * change could be observed". The event IS the observation; the job is what it
 * queues.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Kernel\Contracts\FlowTimerControlInterface;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\CalendarBatch;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Recomputes every open timer measured against one changed calendar.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
class RecomputeTimersForCalendarJob extends QueuedJob implements CalendarRecomputeJobInterface {

	/**
	 * Where the timers are.
	 *
	 * @var FlowTimerMapperInterface
	 */
	private readonly FlowTimerMapperInterface $timers;

	/**
	 * The supersession path, reused whole.
	 *
	 * @var FlowTimerControlInterface
	 */
	private readonly FlowTimerControlInterface $service;

	/**
	 * The rule.
	 *
	 * @var CalendarRecomputeInterface
	 */
	private readonly CalendarRecomputeInterface $recompute;

	/**
	 * Logger, taken from the JobRuntime.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime $runtime The job runtime: scheduler clock and run log.
	 * @param RecomputeTimersForCalendarJobServices $services The timers, the supersession path and the rule.
	 */
	public function __construct(
		JobRuntime $runtime,
		RecomputeTimersForCalendarJobServices $services,
	) {
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
		$this->timers = $services->timers;
		$this->service = $services->service;
		$this->recompute = $services->recompute;
	}//end __construct()

	/**
	 * Run the recompute for one calendar version.
	 *
	 * @param mixed $argument `['slug' => string, 'version' => string]`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		[$slug, $version] = $this->slugAndVersion(argument: $argument);
		if ($slug === '' || $version === '') {
			$this->logger->warning('[RecomputeTimersForCalendarJob] queued without a slug and a version; nothing to do');
			return;
		}

		try {
			$this->recomputeCalendar(slug: $slug, version: $version);
		} catch (Throwable $e) {
			// 🔴 The mark is NOT written on a failure, deliberately. A pass that
			// died halfway must be allowed to run again; marking it done would
			// leave the timers it never reached on a stale deadline, with the
			// log claiming the calendar was handled.
			$this->logger->error(
				sprintf('[RecomputeTimersForCalendarJob] %s version %s failed: %s', $slug, $version, $e->getMessage())
			);
		}
	}//end run()

	/**
	 * The trimmed slug and version from the queued argument; empty when absent.
	 *
	 * @param mixed $argument `['slug' => string, 'version' => string]`.
	 *
	 * @return array{0: string, 1: string} The slug and the version.
	 */
	private function slugAndVersion($argument): array {
		$arguments = [];
		if (is_array($argument) === true) {
			$arguments = $argument;
		}

		return [
			trim((string)($arguments['slug'] ?? '')),
			trim((string)($arguments['version'] ?? '')),
		];
	}//end slugAndVersion()

	/**
	 * Re-project the open timers against one calendar version and mark it ran unless skipped.
	 *
	 * @param string $slug    The changed calendar.
	 * @param string $version Its new version.
	 *
	 * @return void
	 */
	private function recomputeCalendar(string $slug, string $version): void {
		$counts = $this->recompute->recompute(batch: new CalendarBatch(
			slug: $slug,
			version: $version,
			timers: $this->candidates(slug: $slug),
			supersede: $this->supersedeTimer(...)
		));

		if ($counts['skipped'] === false) {
			$this->recompute->markRan(slug: $slug, version: $version);
		}
	}//end recomputeCalendar()

	/**
	 * Supersede one timer whose moment moved under a calendar change.
	 *
	 * The EXISTING supersession path, reused whole: it writes the history and
	 * re-inherits the rungs that have already fired, so a calendar change lands
	 * in the ledger looking like an anchor move with a different reason. The
	 * anchor itself has NOT moved, so it is handed back unchanged — what moved
	 * is the calendar under it.
	 *
	 * @param FlowTimer $timer  The timer.
	 * @param string    $reason Why it moved.
	 *
	 * @return void
	 */
	private function supersedeTimer(FlowTimer $timer, string $reason): void {
		$this->service->supersede(
			move: new TimerAnchorMove(uuid: (string)$timer->getUuid(), anchorEventAt: ($timer->getAnchorAt() ?? $timer->getRunningSince())),
			change: new TimerChange(reason: $reason, actor: CalendarRecomputeInterface::ACTOR)
		);
	}//end supersedeTimer()

	/**
	 * The open timers, in bounded pages ordered by id (D-2).
	 *
	 * A GENERATOR, not an array: the point of batching is that a hundred
	 * thousand timers never exist in memory at once, and returning an array
	 * would make the page size decorative.
	 *
	 * It walks `armed` and `suspended` separately because that is the pager the
	 * engine already has, and it is ordered by `id` — an index read with a
	 * cursor, so a pass killed halfway resumes from where it stopped rather
	 * than re-examining from the start.
	 *
	 * 🔑 IT DOES NOT NARROW BY CALENDAR IN SQL, and that is a measured choice
	 * rather than an oversight. A timer naming ANOTHER calendar cannot resolve
	 * to the changed one, so narrowing would be sound — but the index task 1.1
	 * names has not landed, and an unindexed `calendar_slug IS NULL OR
	 * calendar_slug = ?` over the whole table is slower than paging the open
	 * timers, which are the small set. When the index exists this becomes the
	 * two reads D-3 describes; the RULE does not change, because the rule is
	 * `CalendarDependency` either way.
	 *
	 * @param string $slug The changed calendar, for the log.
	 *
	 * @return \Generator<FlowTimer> The candidates.
	 */
	private function candidates(string $slug): \Generator {
		foreach ([FlowTimer::STATE_ARMED, FlowTimer::STATE_SUSPENDED] as $state) {
			$inState = $this->candidatesInState(state: $state);
			foreach ($inState as $timer) {
				yield $timer;
			}

			// An unreadable page ends the whole walk, not only this state.
			$failure = $inState->getReturn();
			if ($failure instanceof Throwable) {
				$this->logger->error(
					sprintf('[RecomputeTimersForCalendarJob] could not page %s timers for %s: %s', $state, $slug, $failure->getMessage())
				);
				return;
			}
		}
	}//end candidates()

	/**
	 * The open timers in one state, page by page from the lowest id.
	 *
	 * @param string $state The timer state.
	 *
	 * @return \Generator<FlowTimer> The timers; returns the failure when a page could not be read, else null.
	 */
	private function candidatesInState(string $state): \Generator {
		$afterId = 0;
		do {
			$page = $this->page(state: $state, afterId: $afterId);
			if ($page instanceof Throwable) {
				return $page;
			}

			foreach ($page as $timer) {
				$afterId = max($afterId, (int)$timer->getId());
				yield $timer;
			}
			$fullPage = (count($page) >= CalendarRecomputeInterface::BATCH);
		} while ($fullPage === true);

		return null;
	}//end candidatesInState()

	/**
	 * One page of timers in a state after an id, or the failure when it could not be read.
	 *
	 * @param string $state   The timer state.
	 * @param int    $afterId The cursor.
	 *
	 * @return array<FlowTimer>|Throwable The page, or why it could not be read.
	 */
	private function page(string $state, int $afterId): array|Throwable {
		try {
			return $this->timers->findByStatePaged(
				state: $state,
				cursor: new IdCursor(afterId: $afterId, limit: CalendarRecomputeInterface::BATCH)
			);
		} catch (Throwable $e) {
			return $e;
		}
	}//end page()
}//end class
