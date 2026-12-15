<?php

/**
 * A calendar changed, so the deadlines measured against it are re-projected
 * (row Q8.17).
 *
 * The register's note: "Nothing recomputes. Five private holiday
 * implementations in `lib/Service/`, so there is no single place a calendar
 * change could be observed." `flow-business-timers` re-arms a timer when its
 * ANCHOR moves; nothing reacted to a calendar edit, so an administrator adding
 * a closure day moved nobody's deadline and every term that crossed it was
 * quietly a day out.
 *
 * 🔑 SUPERSEDE, DO NOT MUTATE (D-4). The existing supersession path already
 * writes the history and already re-inherits the rungs that have fired, so a
 * calendar change lands in the ledger looking exactly like an anchor move with
 * a different reason. Nothing new has to explain itself, and the "a 7-day
 * warning already sent is not repeated" requirement is satisfied by the code
 * that already satisfies it for anchor moves.
 *
 * 🔴 AND THE PROJECTION IS THE ENGINE'S OWN FORMULA, not a second one. The fire
 * moment is `runningSince + max(0, budget - consumed)` in the timer's own unit,
 * which is what `FlowTimerService::recompute()` computes. A recompute that
 * decided "moved" by a different rule than the one that will store the new
 * moment would supersede timers that do not move and skip timers that do, and
 * both failures are invisible in a count.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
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

namespace OCA\OpenRegister\Service\Flow\Timer;

use OCA\OpenRegister\Db\FlowTimer;
use DateTimeImmutable;
use DateTimeInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-projects the timers a changed calendar governs, once per calendar version.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
class CalendarRecompute implements CalendarRecomputeInterface {

	/**
	 * Where the "this version has been done" marks are kept.
	 *
	 * @var string
	 */
	public const DONE_KEY_PREFIX = 'calendar_recompute_done_';

	/**
	 * Constructor.
	 *
	 * @param CalendarRecomputeSources $sources   The dependency question, the resolver and the engine.
	 * @param IAppConfig               $appConfig Where the idempotency mark lives.
	 * @param LoggerInterface          $logger    The logger.
	 */
	public function __construct(
		private readonly CalendarRecomputeSources $sources,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this calendar version has already been recomputed.
	 *
	 * 🔑 THE KEY IS (SLUG, VERSION), NOT THE SLUG. A second event for the SAME
	 * version is a duplicate and must do nothing; a second event for a LATER
	 * version is a second edit and must run. Keying on the slug alone would
	 * make the second edit of the day a no-op, which is the failure that would
	 * be found months later by a deadline that never moved.
	 *
	 * @param string $slug    The calendar.
	 * @param string $version The calendar object's version.
	 *
	 * @return bool True when it has run.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function alreadyRan(string $slug, string $version): bool {
		return ($this->appConfig->getValueString('openregister', $this->doneKey(slug: $slug), '') === $version);
	}//end alreadyRan()

	/**
	 * Record that this calendar version has been recomputed.
	 *
	 * @param string $slug    The calendar.
	 * @param string $version The version.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function markRan(string $slug, string $version): void {
		$this->appConfig->setValueString('openregister', $this->doneKey(slug: $slug), $version);
	}//end markRan()

	/**
	 * Re-project every timer in this batch that the changed calendar governs.
	 *
	 * @param CalendarBatch $batch The calendar, its version, the timers and the supersede action.
	 *
	 * @return array{examined: int, moved: int, unchanged: int, unresolvable: int, deferred: int, skipped: bool} The counts.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function recompute(CalendarBatch $batch): array {
		if ($this->alreadyRan(slug: $batch->slug, version: $batch->version) === true) {
			return $this->skipped(batch: $batch);
		}

		$counts = ['examined' => 0, 'moved' => 0, 'unchanged' => 0, 'unresolvable' => 0, 'deferred' => 0, 'skipped' => false];

		foreach ($batch->timers as $timer) {
			$counts['examined']++;
			$outcome = ($this->outcomeFor(timer: $timer, slug: $batch->slug) ?? $this->superseded(timer: $timer, batch: $batch));
			$counts[$outcome]++;
		}

		$this->logCounts(batch: $batch, counts: $counts);

		return $counts;
	}//end recompute()

	/**
	 * The counts of a batch whose calendar version has already been recomputed.
	 *
	 * @param CalendarBatch $batch The batch.
	 *
	 * @return array{examined: int, moved: int, unchanged: int, unresolvable: int, deferred: int, skipped: bool} All zero, skipped.
	 */
	private function skipped(CalendarBatch $batch): array {
		$this->logger->info(
			sprintf('[CalendarRecompute] %s version %s has already been recomputed; skipping', $batch->slug, $batch->version)
		);

		return ['examined' => 0, 'moved' => 0, 'unchanged' => 0, 'unresolvable' => 0, 'deferred' => 0, 'skipped' => true];
	}//end skipped()

	/**
	 * Log what one batch did.
	 *
	 * @param CalendarBatch      $batch  The batch.
	 * @param array<string, int> $counts Its counts.
	 *
	 * @return void
	 */
	private function logCounts(CalendarBatch $batch, array $counts): void {
		$this->logger->info(
			sprintf(
				'[CalendarRecompute] %s version %s: examined %d, moved %d, unchanged %d, deferred %d, unresolvable %d',
				$batch->slug,
				$batch->version,
				$counts['examined'],
				$counts['moved'],
				$counts['unchanged'],
				$counts['deferred'],
				$counts['unresolvable']
			)
		);
	}//end logCounts()

	/**
	 * What became of ONE timer without superseding it, as the counter key to
	 * raise, or null when its moment moved and it must be superseded.
	 *
	 * @param FlowTimer $timer The timer.
	 * @param string    $slug  The changed calendar.
	 *
	 * @return string|null One of unchanged, deferred or unresolvable; null to supersede.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function outcomeFor(FlowTimer $timer, string $slug): ?string {
		$verdict = $this->sources->dependency->verdictFor(timer: $timer, changedSlug: $slug);

		if ($verdict === CalendarDependency::UNRESOLVABLE) {
			return 'unresolvable';
		}

		if ($verdict === CalendarDependency::INDEPENDENT) {
			return 'unchanged';
		}

		// 🔑 A SUSPENDED TIMER IS NOT SUPERSEDED, and D-5 says why without
		// quite saying this: its remaining budget is re-projected against the
		// calendar at RESUME, so its moment is already going to be right. It
		// has no stored `fireAt` either — `recompute()` nulls it for anything
		// not armed — so "did the moment move" has nothing to compare, and
		// superseding it would write a successor with no fire moment. Counted
		// separately rather than folded into `unchanged`, because "will be
		// correct later" and "is correct now" are different facts.
		if ($timer->getState() !== FlowTimer::STATE_ARMED) {
			return 'deferred';
		}

		return $this->armedOutcome(timer: $timer, slug: $slug);
	}//end outcomeFor()

	/**
	 * For an armed timer: unresolvable when it cannot be projected, unchanged
	 * when its stored moment already matches, null when it moved.
	 *
	 * @param FlowTimer $timer The armed timer.
	 * @param string    $slug  The changed calendar.
	 *
	 * @return string|null The counter key, or null to supersede.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function armedOutcome(FlowTimer $timer, string $slug): ?string {
		$projected = $this->projectedFireAt(timer: $timer, slug: $slug);
		if ($projected === null) {
			return 'unresolvable';
		}

		$stored = $timer->getFireAt();
		if ($stored !== null && $stored->getTimestamp() === $projected) {
			return 'unchanged';
		}

		return null;
	}//end armedOutcome()

	/**
	 * Supersede a timer whose moment moved, as the counter key to raise.
	 *
	 * The supersede action is handed the batch's reason, which names the
	 * calendar version, so the ledger row says which edit moved the deadline.
	 *
	 * @param FlowTimer     $timer The timer.
	 * @param CalendarBatch $batch The batch: the changed calendar and the supersede action.
	 *
	 * @return string Moved, or unresolvable when superseding failed.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function superseded(FlowTimer $timer, CalendarBatch $batch): string {
		try {
			($batch->supersede)($timer, $batch->reason());
			return 'moved';
		} catch (Throwable $e) {
			// One timer that cannot be superseded must not abandon the rest:
			// the batch is thousands of other people's deadlines.
			$this->logger->error($this->failureLine(timer: $timer, why: sprintf('superseded for %s: %s', $batch->slug, $e->getMessage())));
			return 'unresolvable';
		}
	}//end superseded()

	/**
	 * The fire moment this timer would have under the changed calendar.
	 *
	 * The SAME formula `FlowTimerService::recompute()` uses, deliberately: a
	 * projection that disagrees with the one that stores the result supersedes
	 * timers that do not move and skips timers that do.
	 *
	 * @param FlowTimer $timer The timer.
	 * @param string    $slug  The changed calendar.
	 *
	 * @return int|null The projected timestamp, or null when it cannot be computed.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function projectedFireAt(FlowTimer $timer, string $slug): ?int {
		$runningSince = $timer->getRunningSince();
		if ($runningSince === null) {
			return null;
		}

		try {
			return $this->project(timer: $timer, runningSince: $runningSince);
		} catch (Throwable $e) {
			$this->logger->warning($this->failureLine(timer: $timer, why: sprintf('projected against %s: %s', $slug, $e->getMessage())));
			return null;
		}
	}//end projectedFireAt()

	/**
	 * The fire moment of a running timer: its start plus its remaining budget,
	 * counted in its own unit against its own calendar.
	 *
	 * @param FlowTimer         $timer        The timer.
	 * @param DateTimeInterface $runningSince When its budget started running.
	 *
	 * @return int The projected timestamp.
	 *
	 * @throws Throwable When the calendar cannot be resolved or the addition fails.
	 */
	private function project(FlowTimer $timer, DateTimeInterface $runningSince): int {
		$calendar = $this->sources->calendars->resolve(
			calendarSlug: $timer->getCalendarSlug(),
			organisation: $timer->getOrganisation()
		);

		$remaining = ((float)$timer->getBudgetValue() - (float)$timer->getConsumedValue());

		return $this->sources->calculator->add(
			addition: new SlaAddition(
				start: DateTimeImmutable::createFromInterface($runningSince),
				value: max(0.0, $remaining),
				unit: (string)$timer->getBudgetUnit(),
				calendar: $calendar
			)
		)->getTimestamp();
	}//end project()

	/**
	 * The log line for one timer that could not be handled.
	 *
	 * @param FlowTimer $timer The timer.
	 * @param string    $why   What could not be done to it, against which calendar, and why.
	 *
	 * @return string The line.
	 */
	private function failureLine(FlowTimer $timer, string $why): string {
		return sprintf('[CalendarRecompute] timer %s could not be %s', (string)$timer->getUuid(), $why);
	}//end failureLine()

	/**
	 * The app-config key holding the last recomputed version of one calendar.
	 *
	 * @param string $slug The calendar.
	 *
	 * @return string The key.
	 */
	private function doneKey(string $slug): string {
		return (self::DONE_KEY_PREFIX . $slug);
	}//end doneKey()
}//end class
