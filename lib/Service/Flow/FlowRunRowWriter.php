<?php

/**
 * Writes a flow run's own status row: running, queued, touched or failed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Split out of FlowRunService so the service that walks a run does not also carry every status write and its clock.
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

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use Throwable;

/**
 * The status writes of a flow run, each stamped with the time it happened.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunRowWriter {
	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $mapper The run rows.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Mark a run running and save it.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function setRunning(FlowRun $run): void {
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$this->save(run: $run);
	}//end setRunning()

	/**
	 * Hand a run back to the queue.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRun The saved run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function requeue(FlowRun $run): FlowRun {
		$run->setStatus(FlowRun::STATUS_QUEUED);

		return $this->save(run: $run);
	}//end requeue()

	/**
	 * Save a run with a fresh `updated` stamp and nothing else changed here.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRun The saved run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function save(FlowRun $run): FlowRun {
		$run->setUpdated(new DateTime());

		return $this->mapper->update($run);
	}//end save()

	/**
	 * Fail a run with the error that stopped it.
	 *
	 * @param FlowRun   $run   The run.
	 * @param Throwable $error What stopped it.
	 *
	 * @return FlowRun The saved run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function failWith(FlowRun $run, Throwable $error): FlowRun {
		return $this->fail(run: $run, message: $error->getMessage());
	}//end failWith()

	/**
	 * Fail a run whose node is not part of the graph the run is pinned to.
	 *
	 * @param FlowRun $run    The run.
	 * @param string  $nodeId The node it asked for.
	 *
	 * @return FlowRun The saved run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function failMissingNode(FlowRun $run, string $nodeId): FlowRun {
		return $this->fail(
			run: $run,
			message: sprintf('Node "%s" is not part of the published graph this run is pinned to.', $nodeId)
		);
	}//end failMissingNode()

	/**
	 * Fail a run whose pinned version could not be resolved.
	 *
	 * The run is never moved to another version, and its `updated` stamp is
	 * left as it was, as before this class existed.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return FlowRun The run, as saved.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function failUnresolvableVersion(FlowRun $run): FlowRun {
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError(sprintf(
			'Version %s of flow "%s" could not be resolved, so this run cannot continue. '
			. 'It has NOT been moved to another version.',
			(string)($run->getFlowVersion() ?? 'unknown'),
			(string)$run->getFlowId()
		));

		$this->mapper->update($run);

		return $run;
	}//end failUnresolvableVersion()

	/**
	 * Fail a run with a message.
	 *
	 * @param FlowRun $run     The run.
	 * @param string  $message Why it failed.
	 *
	 * @return FlowRun The saved run.
	 */
	private function fail(FlowRun $run, string $message): FlowRun {
		$run->setStatus(FlowRun::STATUS_FAILED);
		$run->setError($message);

		return $this->save(run: $run);
	}//end fail()
}//end class
