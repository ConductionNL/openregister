<?php

/**
 * What the FlowRunWorker writes to the log about the runs it settled, expired, failed and swept.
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

use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;

/**
 * The log lines of one FlowRunWorker pass. Each line is written only when
 * there is something to report, so a pass that found nothing stays silent.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunWorkerLog {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger the lines go to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log how many parked runs a consent sweep released and failed.
	 *
	 * @param array{released: int, failed: int} $outcome The sweep outcome.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function settled(array $outcome): void {
		$this->logger->info(
			message: '[FlowRunWorker] Settled parked runs',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'released' => $outcome['released'],
				'failed' => $outcome['failed'],
			]
		);
	}//end settled()

	/**
	 * Log the queued runs an expiry pass expired, if any.
	 *
	 * @param array<int, mixed> $expired The expired runs.
	 * @param int               $hours   The queued TTL in hours.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function expiredQueued(array $expired, int $hours): void {
		if ($expired !== []) {
			$this->logger->warning(
				message: '[FlowRunWorker] Expired queued runs that waited past their TTL',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'expired' => count($expired),
					'ttlHours' => $hours,
				]
			);
		}
	}//end expiredQueued()

	/**
	 * Log how many orphaned locks a sweep released, when it released any.
	 *
	 * @param int $released The locks released.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function sweptLocks(int $released): void {
		if ($released > 0) {
			$this->logger->info(sprintf('[FlowRunWorker] Swept %d orphaned object lock(s).', $released));
		}
	}//end sweptLocks()

	/**
	 * Log a run the worker failed, with the run and its flow.
	 *
	 * @param string  $message The log message.
	 * @param FlowRun $run     The failed run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function failedRun(string $message, FlowRun $run): void {
		$this->logger->warning(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'run' => $run->getUuid(),
				'flow' => $run->getFlowId(),
			]
		);
	}//end failedRun()
}//end class
