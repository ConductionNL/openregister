<?php

/**
 * Copies a finished flow run's outcome onto its flow.
 *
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

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies a finished run's outcome onto its flow, so the flow list answers "how did it last go?".
 *
 * Split from {@see FlowRunResultWriter}: reading and writing the flow is its own
 * collaborator, and a failure here is logged and never fails the run.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowLastRunRecorder {

	/**
	 * The terminal statuses a flow records as its last run.
	 *
	 * @var string[]
	 */
	private const LAST_RUN_STATUSES = [
		FlowRun::STATUS_COMPLETED,
		FlowRun::STATUS_STOPPED,
		FlowRun::STATUS_FAILED,
		FlowRun::STATUS_DEAD_LETTER,
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Lazily resolves the flow mapper.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Copy a finished run's outcome onto its flow.
	 *
	 * On a TERMINAL state only. A queued or running run has no outcome yet, and
	 * a suspended one is mid-flight — writing any of those would make the flow
	 * list answer "how did it last go?" with "it hasn't finished", which is a
	 * different question. A suspended run that later completes writes here on
	 * that completion, so nothing is lost by waiting.
	 *
	 * Failure to write is logged and swallowed: this is a reporting
	 * convenience, and losing it must never turn a completed run into a failed
	 * one.
	 *
	 * @param FlowRun $run The run that just reached a terminal state.
	 * @param string $status That terminal status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function record(FlowRun $run, string $status): void {
		$flowId = trim((string)$run->getFlowId());
		if (in_array($status, self::LAST_RUN_STATUSES, true) === false || $flowId === '') {
			return;
		}

		try {
			$this->writeLastRun(run: $run, status: $status);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[FlowLastRunRecorder] Could not record the last run on its flow: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $flowId]
			);
		}//end try

	}//end record()

	/**
	 * Write a run's uuid, status, message and time onto its flow.
	 *
	 * @param FlowRun $run    The run that just reached a terminal state, with a flow id.
	 * @param string  $status That terminal status.
	 *
	 * @return void
	 *
	 * @throws Throwable When the flow cannot be read or written.
	 */
	private function writeLastRun(FlowRun $run, string $status): void {
		$mapper = $this->container->get('OCA\OpenRegister\Db\FlowMapper');
		$flow = $mapper->findByUuid(trim((string)$run->getFlowId()));

		$flow->setLastRunUuid($run->getUuid());
		$flow->setLastRunStatus($status);
		$flow->setLastRunMessage($run->getError());
		$flow->setLastRunAt(new DateTime());

		$mapper->update($flow);
	}//end writeLastRun()
}//end class
