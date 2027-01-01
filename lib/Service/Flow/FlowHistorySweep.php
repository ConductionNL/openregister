<?php

/**
 * Flow history sweep
 *
 * What a deleted flow takes with it: its runs (each run's steps first), its
 * carried state and its version rows. A failure is logged and never thrown,
 * because the flow itself is already gone. Split out of FlowService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Flow
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use Throwable;

/**
 * Removes the history of a deleted flow.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowHistorySweep {
	/**
	 * Constructor.
	 *
	 * @param FlowDeletionSweep   $sweep    The runs, step rows and carried state a deleted flow takes with it.
	 * @param FlowServicePlatform $platform The log and the lazy service lookup (for the version rows).
	 */
	public function __construct(
		private readonly FlowDeletionSweep $sweep,
		private readonly FlowServicePlatform $platform,
	) {
	}//end __construct()

	/**
	 * Remove a deleted flow's runs, steps, state and versions; a failure is logged, never thrown.
	 *
	 * @param string $uuid The deleted flow's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function sweep(string $uuid): void {
		// The execution history goes with the trigger rows, by the same reasoning. `flow_runs` and
		// `flow_state` key on the flow UUID, so once the flow row is gone every
		// one of those rows is unreachable through any read path the app has —
		// there is no endpoint that lists or deletes a run except by its flow.
		// Left behind they are pure landfill: measured on the dev instance,
		// 493 runs across 80 already-deleted flows, plus 4 state rows.
		//
		// Steps are removed BEFORE nothing else can name them: `deleteByFlow()`
		// returns the run uuids precisely because `flow_run_steps` keys on the
		// run, not the flow, so dropping the runs first would strand the steps
		// with no way left to find them.
		try {
			$this->deleteRuns(uuid: $uuid);
			$this->sweep->state->deleteByFlow(flowId: $uuid);

			// 🔴 AND ITS VERSION ROWS, for exactly the same reason — I added
			// the table and did not extend this cascade, so every deleted flow
			// left its versions behind. Measured on the dev instance: 38
			// orphans, and no way to reach them, since every read is by flow.
			//
			// Safe precisely BECAUSE the runs went first: a version row exists
			// so an in-flight run can resolve the graph it was pinned to, and
			// this method has just deleted every run of this flow. Nothing can
			// still be pinned to them.
			//
			// `openregister_flow_defs` is deliberately NOT touched. It is
			// content-addressed and SHARED — two flows holding the same graph
			// share one row — so deleting by flow would pull a definition out
			// from under an unrelated flow's version.
			$this->platform->container->get(FlowVersionMapperInterface::class)->deleteByFlow(flowUuid: $uuid);
		} catch (Throwable $e) {
			// The flow itself is already gone, so this must not turn a
			// successful delete into an error the caller has to retry — a retry
			// would 404 on the flow and never reach this cascade anyway.
			$this->platform->logger->warning(
				message: '[FlowService] Deleted flow ' . $uuid . ' but could not sweep its history: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end sweep()

	/**
	 * Remove a flow's runs, each run's steps first so none is stranded.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return void
	 */
	private function deleteRuns(string $uuid): void {
		$runUuids = $this->sweep->runs->deleteByFlow(flowId: $uuid);
		foreach ($runUuids as $runUuid) {
			$this->sweep->steps->deleteByRun(runUuid: $runUuid);
		}
	}//end deleteRuns()
}//end class
