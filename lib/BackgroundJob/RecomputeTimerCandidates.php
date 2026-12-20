<?php

/**
 * RecomputeTimerCandidates — the open timers a calendar recompute walks.
 *
 * Split out of {@see RecomputeTimersForCalendarJob}: the bounded, id-ordered
 * pager over the `armed` and `suspended` timers.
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
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pages the open timers for a calendar recompute.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
class RecomputeTimerCandidates {
	/**
	 * Constructor.
	 *
	 * @param FlowTimerMapperInterface $timers Where the timers are.
	 * @param LoggerInterface          $logger Logs a page that could not be read.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowTimerMapperInterface $timers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-the-recompute-is-bounded-and-idempotent
	 */
	public function candidates(string $slug): \Generator {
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
