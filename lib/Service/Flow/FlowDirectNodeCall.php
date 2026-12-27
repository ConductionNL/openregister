<?php

/**
 * Dispatches one node of a direct-invoke run on its subject and records the outcome on the run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Split out of FlowRunService::runNode(), which keeps the version pin, the node lookup and the status writes.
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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One direct node call: hop, dispatch, and the completed or failed outcome.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowDirectNodeCall {
	/**
	 * Constructor.
	 *
	 * @param FlowRunStartBuilder $dispatchers Builds the guarded dispatcher.
	 * @param FlowStepHistory     $history     Records the step.
	 * @param LoggerInterface     $logger      Logs a failed step.
	 */
	public function __construct(
		private readonly FlowRunStartBuilder $dispatchers,
		private readonly FlowStepHistory $history,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Dispatch one node on the subject and record its outcome on the run.
	 *
	 * A step that throws is recorded as a failed outcome, never rethrown.
	 *
	 * @param FlowRun      $run     The run.
	 * @param object       $subject The subject.
	 * @param array        $step    The node, with the caller's config applied.
	 * @param FlowRunGuard $guard   The run's liveness handle.
	 * @param array        $context The node context.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems::fromSubject/normalise are stateless value normalisers.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function invoke(FlowRun $run, object $subject, array $step, FlowRunGuard $guard, array $context): void {
		$items = FlowItems::fromSubject(subject: $subject);
		$nodeId = (string)(($run->getContext() ?? [])[FlowRunServiceInterface::NODE_ID_CONTEXT_KEY] ?? '');
		$hop = new FlowNodeHop(nodeId: $nodeId, stepType: (string)($step['type'] ?? ''), startedAt: microtime(true));
		$call = new FlowNodeCallRun(run: $run, hop: $hop, context: $context, itemsIn: count($items));
		$outcome = new FlowNodeCallOutcome(history: $this->history, logger: $this->logger);

		try {
			$output = FlowItems::normalise(value: $this->dispatchers->dispatcherFor(guard: $guard)->dispatch(step: $step, items: $items, context: $context));
			$outcome->complete(call: $call, output: $output);
		} catch (Throwable $e) {
			$outcome->fail(call: $call, error: $e);
		}
	}//end invoke()
}//end class
