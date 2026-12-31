<?php

/**
 * Names whose rights a flow run executes with, or refuses the run.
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

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A run is only runnable if it names whose rights it executes with: this
 * resolves the attribution, and refuses (recording the refusal on the flow)
 * when nothing names one.
 *
 * Split from {@see FlowRunService}.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */
final class FlowRunAdmission {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Lazily resolves the collaborators.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Who a run executes as and which tenant it belongs to, refusing a run that names nobody.
	 *
	 * @param string              $flowId  The flow id.
	 * @param FlowRunQueueOptions $options The dispatch options: trigger and requested user.
	 *
	 * @return array<string, mixed> The resolved attribution; its `user` is never null.
	 *
	 * @throws FlowUnattributed When nobody is named to run as.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function admit(string $flowId, FlowRunQueueOptions $options): array {
		// A run is only runnable if it names WHOSE RIGHTS it executes with, and
		// only listable if it names WHICH tenant it belongs to.
		//
		// This is the general form of a defect this codebase has now patched
		// five times one call site at a time (or#2158: FlowMcpToolProvider,
		// FlowRunService::executePass(), FlowRunController::test(), and
		// FlowScheduleService::fire(), which spells out that an ownerless run
		// makes every attribution-requiring node refuse — ObjectWriteNode
		// answers "this flow run has no owner"). Fixing it HERE covers all six
		// dispatch paths for the same reason the dead-end refusal lives here,
		// so the next path added inherits it instead of becoming the sixth.
		$attribution = (new FlowRunAttribution($this->container, $this->logger))
			->resolve(flowId: $flowId, user: $options->user, trigger: $options->trigger);

		// REFUSE, rather than record a run every node will reject one at a time.
		//
		// The old behaviour wrote the row and let each attribution-requiring
		// node fail separately, which surfaced as a per-node PERMISSION error
		// ("User 'Anonymous' does not have permission to…") for what is actually
		// a DISPATCH problem. That reads as "this user may not do this" when the
		// truth is "nobody was named", and the two want opposite fixes — one
		// sends you to the RBAC config, the other to the trigger.
		//
		// Refusing here also means a half-executed run cannot exist: without
		// this guard the nodes BEFORE the first object write still ran, so a
		// flow could send mail and then fail to record why.
		if ($attribution['user'] === null) {
			$this->refuseUnattributed(refusal: new FlowUnattributed(flowId: $flowId, trigger: $options->trigger, reason: ($attribution['refusal'] ?? null)));
		}

		return $attribution;
	}//end admit()

	/**
	 * Log, record on the flow, and throw the refusal of a run nothing attributes.
	 *
	 * @param FlowUnattributed $refusal The refusal, naming the flow and the trigger.
	 *
	 * @return never
	 *
	 * @throws FlowUnattributed Always: the refusal itself.
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	private function refuseUnattributed(FlowUnattributed $refusal): never {
		$this->logger->warning(
			message: '[FlowRunService] Refused to queue an unattributed run',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => $refusal->getFlowId(),
				'trigger' => $refusal->getTrigger(),
			]
		);

		(new FlowUnattributedRecorder(container: $this->container, logger: $this->logger))->record(refusal: $refusal);

		throw $refusal;
	}//end refuseUnattributed()
}//end class
