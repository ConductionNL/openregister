<?php

/**
 * Logs how a walk failed: a failed step with its policy, or a reached walk limit.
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
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The warnings both walks write when a step fails or a run reaches its limit.
 *
 * Moved out of FlowEngine, which both walks share it with, so the engine stays
 * under phpmd's method limit.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
final class FlowStepFailureLog {
	/**
	 * Set up the log.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Log a failed step with its onError policy, and return that policy.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop   The failed hop.
	 * @param Throwable                 $error The failure.
	 *
	 * @return string The step's onError policy through {@see FlowErrorPolicy::for()}; `stop` when it declares none or an unknown one.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowErrorPolicy is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function record(FlowWalkHop|FlowStreamHop $hop, Throwable $error): string {
		// One reading of the policy for both walks and the worker; an unknown
		// policy reads as `stop`, while the log still shows what was written.
		$policy = FlowErrorPolicy::for(step: $hop->step);
		$this->logger->warning(
			message: '[FlowEngine] Flow step failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => ($hop->pass->flow['id'] ?? null),
				'transition' => $hop->name(),
				'policy' => FlowErrorPolicy::declared(step: $hop->step),
				'error' => $error->getMessage(),
			]
		);

		return $policy;
	}//end record()

	/**
	 * Report that a run reached its walk limit: the flow's own `limits.maxNodes`,
	 * or else the engine's transition ceiling.
	 *
	 * @param FlowWalkPass|FlowStreamPass $pass          The pass.
	 * @param int                         $engineCeiling The engine's own transition ceiling.
	 *
	 * @return string The run's error.
	 *
	 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
	 */
	public function ceilingReached(FlowWalkPass|FlowStreamPass $pass, int $engineCeiling): string {
		$limit = new FlowWalkLimit(flow: $pass->flow, engineCeiling: $engineCeiling);
		$this->logger->warning(
			message: '[FlowEngine] Flow exceeded the transition ceiling; aborting',
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => ($pass->flow['id'] ?? null), 'ceiling' => $limit->ceiling]
		);

		return $limit->error();
	}//end ceilingReached()
}//end class
