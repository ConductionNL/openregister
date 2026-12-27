<?php

/**
 * The open timers of RecomputeTimersForCalendarJob, read in bounded pages.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use Throwable;

/**
 * Reads the open timers of one state in bounded pages ordered by id.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
final class OpenTimerPages {
	/**
	 * Bundle the reader.
	 *
	 * @param FlowTimerMapperInterface $timers Where the timers are.
	 */
	public function __construct(
		private readonly FlowTimerMapperInterface $timers,
	) {
	}//end __construct()

	/**
	 * The open timers in one state, page by page from the lowest id.
	 *
	 * @param string $state The timer state.
	 *
	 * @return \Generator<FlowTimer> The timers; returns the failure when a page could not be read, else null.
	 */
	public function inState(string $state): \Generator {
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
