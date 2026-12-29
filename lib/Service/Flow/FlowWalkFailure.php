<?php

/**
 * Ends a walk that threw: releases its stream claims and fails the run, saying when it only ran out of time.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Split out of FlowRunService, which keeps the walk itself.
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

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Exception\FlowRunExpired;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The failure path of a walk.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowWalkFailure {
	/**
	 * Constructor.
	 *
	 * @param FlowRunRowWriter $rows   Fails the run.
	 * @param LoggerInterface  $logger Logs the failure.
	 */
	public function __construct(
		private readonly FlowRunRowWriter $rows,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Release the claims a failed walk still holds, so a pass that died inside
	 * the engine does not leave its branches locked until the reaper's cutoff.
	 * Best-effort: the run is being failed anyway, and the reaper remains the
	 * backstop for a release that itself fails.
	 *
	 * @param FlowStreamWalk|null $walk The walk, when there was one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function releaseWalk(?FlowStreamWalk $walk): void {
		if ($walk === null) {
			return;
		}

		try {
			$walk->finalize(enabled: false, forcedTerminal: FlowRun::STATUS_FAILED);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowRunService] Could not release a failed walk\'s claims; the reaper will',
				context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $walk->run()->getUuid(), 'error' => $e->getMessage()]
			);
		}
	}//end releaseWalk()

	/**
	 * Fail a run whose walk threw: a run that stopped at its runtime ceiling is
	 * logged as a warning, anything else as an error.
	 *
	 * The caller has already released the walk's claims.
	 *
	 * @param FlowRun   $run   The run.
	 * @param Throwable $error What the walk threw.
	 *
	 * @return FlowRun The failed run.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function failWalk(FlowRun $run, Throwable $error): FlowRun {
		if ($error instanceof FlowRunExpired) {
			// The run stopped ITSELF at a checkpoint, having used its budget.
			// Recorded as a first-class outcome rather than folded into the crash
			// path below: nothing went wrong with the work, and the message has to
			// say so or every timed-out import reads as a broken flow.
			$this->logExpired(run: $run, error: $error);

			return $this->rows->failWith(run: $run, error: $error);
		}

		// The engine itself failing (rather than a step) is not something
		// the run should be left `running` for — that status would make it
		// look claimed by a worker forever.
		$this->logger->error(
			message: '[FlowRunService] Flow run failed outside the walk',
			context: ['file' => __FILE__, 'line' => __LINE__, 'run' => $run->getUuid(), 'error' => $error->getMessage()]
		);

		return $this->rows->failWith(run: $run, error: $error);
	}//end failWalk()

	/**
	 * Log a run that stopped at its runtime ceiling, as a warning.
	 *
	 * @param FlowRun        $run   The run.
	 * @param FlowRunExpired $error The expiry.
	 *
	 * @return void
	 */
	private function logExpired(FlowRun $run, FlowRunExpired $error): void {
		$this->logger->warning(
			message: '[FlowRunService] Flow run stopped at its runtime ceiling',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $run->getUuid(),
				'flow' => $run->getFlowId(),
				'error' => $error->getMessage(),
			]
		);
	}//end logExpired()
}//end class
