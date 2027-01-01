<?php

/**
 * OpenRegister FlowRunActivitySummary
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

use DateTime;
use OCA\OpenRegister\Db\FlowActivityWindow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunActivityInterface;
use OCA\OpenRegister\Db\FlowRunViewer;

/**
 * Per flow: its most recent run and how many runs started since a moment.
 *
 * The read behind a flow list's "last run" and "runs this week" columns.
 * Both halves apply the same visibility rule as the run history, so the
 * numbers a list shows never count a run its history would hide. Every
 * requested flow gets an entry, a flow with no visible run included, so a
 * caller can tell "never ran" from "not asked".
 *
 * Split out of FlowRunMapper so the mapper stays within phpmd's coupling
 * limit; the mapper keeps the two reads ({@see FlowRunActivityInterface}).
 *
 * @spec openspec/specs/flow-run-summary/spec.md
 */
final class FlowRunActivitySummary {
	/**
	 * Constructor.
	 *
	 * @param FlowRunActivityInterface $runs The run store's count and latest-run reads.
	 */
	public function __construct(
		private readonly FlowRunActivityInterface $runs,
	) {
	}//end __construct()

	/**
	 * Summarise the window's flows for a viewer.
	 *
	 * @param FlowActivityWindow $window The flows to summarise and the moment to count from.
	 * @param FlowRunViewer      $viewer The caller and the flows they own; a null requester means no scoping.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> Keyed by flow id.
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function summarize(FlowActivityWindow $window, FlowRunViewer $viewer): array {
		$summary = $this->emptySummaries(flowIds: $window->flowIds);
		if ($summary === []) {
			return [];
		}

		$ids = array_map(static fn ($id): string => (string)$id, array_keys($summary));

		$counts = $this->runs->countSinceByFlow(window: new FlowActivityWindow(flowIds: $ids, since: $window->since), viewer: $viewer);
		$summary = $this->withRunCounts(summary: $summary, counts: $counts);

		$runs = $this->runs->latestRunsByFlow(flowIds: $ids, viewer: $viewer);
		return $this->withLatestRuns(summary: $summary, runs: $runs);
	}//end summarize()

	/**
	 * One empty summary entry per distinct, non-blank flow id.
	 *
	 * @param array<int, mixed> $flowIds The requested flows.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> Keyed by flow id.
	 */
	private function emptySummaries(array $flowIds): array {
		$summary = [];
		foreach ($flowIds as $flowId) {
			$flowId = trim((string)$flowId);
			if ($flowId !== '') {
				$summary[$flowId] = ['lastRun' => null, 'runsSince' => 0];
			}
		}

		return $summary;
	}//end emptySummaries()

	/**
	 * Write each requested flow's run count into its summary.
	 *
	 * @param array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> $summary The summaries.
	 * @param array<string, int>                                                      $counts  Run counts by flow id.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> The summaries.
	 */
	private function withRunCounts(array $summary, array $counts): array {
		foreach ($counts as $flowId => $count) {
			if (isset($summary[$flowId]) === true) {
				$summary[$flowId]['runsSince'] = $count;
			}
		}

		return $summary;
	}//end withRunCounts()

	/**
	 * Write each requested flow's newest run into its summary.
	 *
	 * @param array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> $summary The summaries.
	 * @param array<int, FlowRun>                                                     $runs    The newest runs.
	 *
	 * @return array<string, array{lastRun: array<string, mixed>|null, runsSince: int}> The summaries.
	 */
	private function withLatestRuns(array $summary, array $runs): array {
		foreach ($runs as $run) {
			$flowId = (string)$run->getFlowId();
			if (isset($summary[$flowId]) === false) {
				continue;
			}

			$summary[$flowId]['lastRun'] = $this->lastRunSummary(run: $run);
		}

		return $summary;
	}//end withLatestRuns()

	/**
	 * The fields a summary shows of a flow's newest run.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array<string, mixed> The run's summary fields.
	 */
	private function lastRunSummary(FlowRun $run): array {
		return [
			'uuid' => $run->getUuid(),
			'status' => $run->getStatus(),
			'outcome' => $run->getOutcome(),
			'error' => $run->getError(),
			'created' => $run->getCreated()?->format(DateTime::ATOM),
			'updated' => $run->getUpdated()?->format(DateTime::ATOM),
		];
	}//end lastRunSummary()
}//end class
