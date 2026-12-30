<?php

/**
 * Queues a flow run: pinned, attributed, delegation-checked and parked when consent is due.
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
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The one place every dispatch path (manual, trigger, schedule, MCP, the
 * workflow-engine operation and a sub-flow call) queues a run.
 *
 * Split from {@see FlowRunService::queueRun()}, which hands the request here.
 *
 * @spec openspec/specs/flow-runs/spec.md
 * @spec openspec/specs/delegated-identity/spec.md
 */
final class FlowRunQueuer {

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $runs      The run rows.
	 * @param ContainerInterface     $container Lazily resolves the collaborators.
	 * @param LoggerInterface        $logger    The logger.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue a run of a flow: pin its published graph, name whose rights it runs
	 * with, check the delegation, build its row and park it when consent is due.
	 *
	 * @param string              $flowId  The flow.
	 * @param FlowRunQueueOptions $options Who, how and with what.
	 *
	 * @return FlowRun The queued (or parked) run.
	 *
	 * @throws FlowUnattributed When nothing names the identity the run would execute as.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function queue(string $flowId, FlowRunQueueOptions $options): FlowRun {
		$trigger = $options->trigger;
		// Every dispatch path arrives here — manual, trigger, schedule, MCP,
		// the workflow-engine operation and a sub-flow call — so this is the
		// one place a refusal covers all of them. Guarding `FlowService::run()`
		// instead would leave cron-fired flows unguarded, and those are most of
		// them.
		// 🔴 WHICH GRAPH WILL THIS RUN, AND IS IT SOUND — both answered here,
		// before anything else is decided. A run that cannot name the graph it
		// will execute must not exist, and the soundness check must judge THAT
		// graph rather than the flow's editable head. Both refusals cover all
		// six dispatch paths because all six funnel through this method.
		$version = (new FlowRunVersionPin($this->container, $this->logger))
			->requirePublishedAndSound(flowId: $flowId, trigger: $trigger);

		$attribution = (new FlowRunAdmission(container: $this->container, logger: $this->logger))->admit(flowId: $flowId, options: $options);

		// 🔴 RE-RESOLVE, never trust the definition. The save-time check answered
		// "may this be saved", against the grants that existed then. A grant can
		// be revoked, expire, or be denied after a schedule is saved and before
		// it ever fires — and the whole point of a revocation is that the next
		// firing stops. Treating a stored trigger as standing authorization would
		// make revocation cosmetic for exactly the runs nobody is watching.
		$consent = new FlowRunConsentGate(runs: $this->runs, container: $this->container, logger: $this->logger);
		$park    = $consent->check(
			run: new DelegatedRun(flowId: $flowId, trigger: $trigger, declaredBy: $attribution['declaredBy'], runAs: $attribution['user'])
		);

		$stamp = new FlowRunStamp(attribution: $attribution, version: $version?->getVersion());
		$run   = (new FlowQueuedRow(container: $this->container, stamp: $stamp))->build(flowId: $flowId, options: $options);

		return $consent->parkIfAwaiting(run: $this->runs->insert($run), park: $park);
	}//end queue()
}//end class
