<?php

/**
 * Runs the one published node a direct-invoke flow run was queued for.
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

use OCA\OpenRegister\Db\FlowRun;
use Psr\Log\LoggerInterface;

/**
 * Runs one pinned direct-invoke run's node: finds the published step, overlays
 * the caller's config, seeds the run's events and invokes the node under the
 * run's guard.
 *
 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
 */
final class FlowNodeRunner {

	/**
	 * Which published step the run names, and the caller's config it accepts.
	 *
	 * @var FlowNodeCallerConfig
	 */
	private readonly FlowNodeCallerConfig $callerConfig;

	/**
	 * Constructor.
	 *
	 * @param FlowRunKit          $kit    The run's collaborators.
	 * @param FlowRunWalkServices $walk   The walk's services: the node registry the published step is looked up in.
	 * @param LoggerInterface     $logger Logs a caller config the step refuses.
	 */
	public function __construct(
		private readonly FlowRunKit $kit,
		FlowRunWalkServices $walk,
		LoggerInterface $logger,
	) {
		$this->callerConfig = new FlowNodeCallerConfig(registry: $walk->registry, logger: $logger);
	}//end __construct()

	/**
	 * Run the one published step a queued, pinned run names, with the caller's config overlaid.
	 *
	 * @param FlowRunPass          $pinned The queued run and the graph it is pinned to.
	 * @param array<string, mixed> $config The caller's config.
	 *
	 * @return FlowRun The saved run.
	 *
	 * @spec openspec/specs/flow-run-node/spec.md#requirement-a-node-type-opts-in-to-direct-invocation
	 */
	public function run(FlowRunPass $pinned, array $config): FlowRun {
		$run = $pinned->run;
		$nodeId = $this->nodeIdOf(run: $run);
		$step = $this->callerConfig->stepById(pinned: $pinned->flow, nodeId: $nodeId);
		if ($step === null) {
			return $this->kit->records()->rows()->failMissingNode(run: $run, nodeId: $nodeId);
		}

		$this->kit->records()->rows()->setRunning(run: $run);
		$this->invokeNode(pinned: $pinned, step: $this->callerConfig->withCallerConfig(step: $step, config: $config));

		return $this->kit->records()->rows()->save(run: $run);
	}//end run()

	/**
	 * The node a direct-invoke run targets, from its context.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return string The node id, or '' when the context names none.
	 */
	private function nodeIdOf(FlowRun $run): string {
		return (string)(($run->getContext() ?? [])[FlowRunServiceInterface::NODE_ID_CONTEXT_KEY] ?? '');
	}//end nodeIdOf()

	/**
	 * Dispatch one node of a direct-invoke run on the subject and record its outcome on the run.
	 *
	 * @param FlowRunPass $pinned The run, its pinned flow document and subject.
	 * @param array       $step   The node, with the caller's config applied.
	 *
	 * @return void
	 */
	private function invokeNode(FlowRunPass $pinned, array $step): void {
		$run = $pinned->run;
		$guard = $this->kit->records()->guards()->guardFor(run: $run, flow: $pinned->flow);
		$context = $this->kit->startParts()->nodeContext()->forNode(run: $run, guard: $guard);
		(new FlowRunEvents())->seed(context: $context, flow: $pinned->flow);
		$this->kit->startParts()->directNodeCall()->invoke(pinned: $pinned, step: $step, guard: $guard, context: $context);
	}//end invokeNode()
}//end class
