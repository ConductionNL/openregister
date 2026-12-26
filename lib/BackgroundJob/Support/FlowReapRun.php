<?php

/**
 * One reap of abandoned flow work: the pass clock and the stale window.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use DateTime;

/**
 * The state the run reaper and the claim reaper of one FlowRunWorker pass
 * share: the pass clock and the window after which work counts as abandoned.
 * Both reapers derive their cutoff from it, so the two can never contradict
 * each other.
 *
 * @spec openspec/specs/flow-stale-runs/spec.md
 */
final class FlowReapRun {

	/**
	 * Constructor.
	 *
	 * @param DateTime $now     The pass clock.
	 * @param int      $minutes Work untouched for more than this many minutes is abandoned.
	 */
	public function __construct(
		public readonly DateTime $now,
		public readonly int $minutes,
	) {
	}//end __construct()

	/**
	 * The moment before which work counts as abandoned.
	 *
	 * @return DateTime A new instance; the pass clock is not modified.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function cutoff(): DateTime {
		return (clone $this->now)->modify('-' . $this->minutes . ' minutes');
	}//end cutoff()

	/**
	 * The error a run reaped from `running` is failed with.
	 *
	 * @return string The reason, naming the stale window.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function staleRunError(): string {
		return sprintf(
			'Abandoned: no worker pass has touched this run for over %d minutes, '
			. 'so the pass that started it did not finish (a fatal, a timeout or a restart). '
			. 'Retry it to run it again from the start.',
			$this->minutes
		);
	}//end staleRunError()
}//end class
