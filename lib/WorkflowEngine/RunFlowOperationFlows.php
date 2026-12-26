<?php

/**
 * The flow store and run queue the Nextcloud Flow operation dispatches through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category WorkflowEngine
 * @package  OCA\OpenRegister\WorkflowEngine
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

namespace OCA\OpenRegister\WorkflowEngine;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;

/**
 * Resolves a flow by name and queues its run, bundled for RunFlowOperation.
 */
final class RunFlowOperationFlows {

	/**
	 * Bundle the services.
	 *
	 * @param FlowMapperInterface     $flows  Resolves a flow by the name the rule configured.
	 * @param FlowRunServiceInterface $runner Queues the run.
	 */
	public function __construct(
		public readonly FlowMapperInterface $flows,
		public readonly FlowRunServiceInterface $runner,
	) {
	}//end __construct()

	/**
	 * Every stored flow (first 500) carrying this name.
	 *
	 * @param string $name The flow's name, as configured on the rule.
	 *
	 * @return array<int, Flow> The flows with that name.
	 *
	 * @throws \Throwable When the flows cannot be listed.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function named(string $name): array {
		$flows = $this->flows->findAllFlows(query: new ListQuery(limit: 500));

		return array_values(array_filter($flows, static fn ($f): bool => $f->getName() === $name));
	}//end named()

	/**
	 * Queue an engine run of the flow, as its owner, for a Nextcloud Flow rule.
	 *
	 * @param Flow                                                   $flow    The dispatchable flow.
	 * @param array{uuid: string|null, register: string, schema: string} $subject The run subject.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the run cannot be queued.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function queue(Flow $flow, array $subject): void {
		$this->runner->queueRun(
			flowId: (string)$flow->getUuid(),
			options: new FlowRunQueueOptions(subject: $subject, trigger: 'nextcloud-flow', user: $flow->getOwner())
		);
	}//end queue()
}//end class
