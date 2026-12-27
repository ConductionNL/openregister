<?php

/**
 * OpenRegister FlowRunFairShares
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;

/**
 * The sharing rule of the work queue: one pass takes up to an equal share of
 * queued runs from each waiting flow, the longest-waiting flow first, so one
 * flow with a deep backlog cannot starve the others.
 *
 * The rule decides; the two reads it is handed do the querying, so it can be
 * tested for what it decides without a database standing in. Split out of
 * FlowRunMapper so the mapper stays within phpmd's class complexity limit.
 *
 * @spec openspec/specs/flow-queue-fairness/spec.md
 */
final class FlowRunFairShares {
	/**
	 * Constructor.
	 *
	 * @param \Closure(int): array<int, string>          $waitingFlows The flows with queued runs, longest-waiting
	 *                                                                first, at most the given number.
	 * @param \Closure(string, int): array<int, FlowRun> $queuedRuns   One flow's queued runs, oldest first, at
	 *                                                                most the given number.
	 */
	public function __construct(
		private readonly \Closure $waitingFlows,
		private readonly \Closure $queuedRuns,
	) {
	}//end __construct()

	/**
	 * The queued runs one pass takes, at most the limit.
	 *
	 * @param int $limit Maximum runs to take in total; below 1 takes nothing.
	 *
	 * @return array<int, FlowRun> The queued runs, flow by flow.
	 *
	 * @spec openspec/specs/flow-queue-fairness/spec.md
	 */
	public function take(int $limit): array {
		if ($limit < 1) {
			return [];
		}

		$flowIds = ($this->waitingFlows)($limit);
		if ($flowIds === []) {
			return [];
		}

		return $this->claim(flowIds: $flowIds, limit: $limit);
	}//end take()

	/**
	 * Take each waiting flow's share of the limit, flow by flow, until the limit is reached.
	 *
	 * @param array<int, mixed> $flowIds The waiting flows.
	 * @param int               $limit   Maximum runs to take in total.
	 *
	 * @return array<int, FlowRun> The queued runs, flow by flow.
	 */
	private function claim(array $flowIds, int $limit): array {
		// Ceil, not floor: with more waiting flows than batch slots a floor
		// would be zero and the pass would claim nothing at all.
		$share = (int)ceil($limit / count($flowIds));
		$runs  = [];

		foreach ($flowIds as $flowId) {
			$remaining = ($limit - count($runs));
			if ($remaining < 1) {
				break;
			}

			foreach (($this->queuedRuns)($flowId, min($share, $remaining)) as $run) {
				$runs[] = $run;
			}
		}

		return $runs;
	}//end claim()
}//end class
