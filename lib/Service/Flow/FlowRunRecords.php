<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The write side of a flow run: its row, its step history, its flow state and its result.
 *
 * Each part is made on demand: none holds state beyond the collaborators given here.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunRecords {
	/**
	 * Minutes a running run must go untouched before cancel treats its process as gone;
	 * the worker's stale reaper reads the same setting.
	 */
	public const DEFAULT_STALE_MINUTES = 15;

	/**
	 * Constructor.
	 *
	 * @param FlowRunStores       $stores    The run rows, flow state, step history and stream persistence.
	 * @param FlowRunWalkServices $walk      The app config (runtime ceiling, stale minutes) and the hop audit.
	 * @param LoggerInterface     $logger    The logger.
	 * @param ContainerInterface  $container Lazily resolves what the result write-back and the queueing need.
	 */
	public function __construct(
		private readonly FlowRunStores $stores,
		private readonly FlowRunWalkServices $walk,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The run's status writes.
	 *
	 * @return FlowRunRowWriter The writer.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function rows(): FlowRunRowWriter {
		return new FlowRunRowWriter(mapper: $this->stores->mapper);
	}//end rows()

	/**
	 * The flow's own state table, bound to the run context.
	 *
	 * @return FlowStateBinding The binding.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function flowState(): FlowStateBinding {
		return new FlowStateBinding(stateMapper: $this->stores->stateMapper, logger: $this->logger);
	}//end flowState()

	/**
	 * The run's step history: its numbering, and its recording.
	 *
	 * @return FlowStepHistory The history recorder.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	public function stepHistory(): FlowStepHistory {
		return new FlowStepHistory(steps: $this->stores->steps, logger: $this->logger, hopAudit: $this->walk->hopAudit);
	}//end stepHistory()

	/**
	 * The write-back of a walk's result onto its run and flow.
	 *
	 * @return FlowRunResultWriter The writer.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function resultWriter(): FlowRunResultWriter {
		return new FlowRunResultWriter(stores: $this->stores, history: $this->stepHistory(), logger: $this->logger, container: $this->container);
	}//end resultWriter()

	/**
	 * The failure path of a walk.
	 *
	 * @return FlowWalkFailure The failure path.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function failure(): FlowWalkFailure {
		return new FlowWalkFailure(rows: $this->rows(), logger: $this->logger);
	}//end failure()

	/**
	 * The queueing of a new run.
	 *
	 * @return FlowRunQueuer The queuer.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function queuer(): FlowRunQueuer {
		return new FlowRunQueuer(runs: $this->stores->mapper, container: $this->container, logger: $this->logger);
	}//end queuer()

	/**
	 * Builds each pass's run guard, with the flow's runtime ceiling.
	 *
	 * @return FlowRunGuardFactory The factory.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function guards(): FlowRunGuardFactory {
		return new FlowRunGuardFactory(mapper: $this->stores->mapper, logger: $this->logger, appConfig: $this->walk->appConfig);
	}//end guards()

	/**
	 * The cancellation of a run, with the instance's `flow_run_stale_minutes` (15 by default)
	 * as the age at which a running run counts as gone.
	 *
	 * @return FlowRunCancellation The cancellation.
	 *
	 * @spec openspec/changes/flow-run-list-and-gone-runs/specs/flow-stale-runs/spec.md
	 */
	public function cancellation(): FlowRunCancellation {
		$goneMinutes = self::DEFAULT_STALE_MINUTES;
		if ($this->walk->appConfig !== null) {
			$goneMinutes = (int)$this->walk->appConfig->getValueString('openregister', 'flow_run_stale_minutes', (string)self::DEFAULT_STALE_MINUTES);
		}

		return new FlowRunCancellation(mapper: $this->stores->mapper, goneMinutes: $goneMinutes);
	}//end cancellation()
}//end class
