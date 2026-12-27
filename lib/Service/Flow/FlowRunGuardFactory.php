<?php

/**
 * Builds a flow run's guard, with the runtime ceiling its flow or the instance sets.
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
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The run guard a pass or a direct-invoked node runs under.
 *
 * Split from {@see FlowRunService}: the runtime ceiling (the flow's own limit,
 * else the instance setting, else an hour) and the guard's clock are one job
 * with their own collaborators.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunGuardFactory {

	/**
	 * How long one run may take, in minutes, when nothing overrides it.
	 *
	 * An hour is far above any flow that is working normally and far below
	 * "forever", which is what the ceiling was before: a run had no time limit
	 * at all, and the only thing that ever stopped a long one was the stale
	 * reaper mistaking it for dead — which did not stop it, it only relabelled
	 * it while it kept running.
	 *
	 * @var integer
	 */
	private const DEFAULT_MAX_RUNTIME_MINUTES = 60;

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $mapper    The run rows the guard beats on.
	 * @param LoggerInterface        $logger    The logger.
	 * @param IAppConfig|null        $appConfig Reads the instance-wide runtime ceiling; null applies the default.
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $mapper,
		private readonly LoggerInterface $logger,
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * The liveness-and-deadline handle for one run of one flow.
	 *
	 * @param FlowRun $run The run being executed.
	 * @param array $flow The resolved flow document being run.
	 *
	 * @return FlowRunGuard The guard for this walk.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	public function guardFor(FlowRun $run, array $flow): FlowRunGuard {
		return new FlowRunGuard(
			mapper: $this->mapper,
			logger: $this->logger,
			clock: new FlowRunGuardClock(
				runUuid: (string)$run->getUuid(),
				// Monotonic seconds, as FlowRunGuardClock::now() reads them.
				startedAt: ((float) hrtime(true) / 1.0e9),
				budget: $this->runtimeBudgetSeconds(flow: $flow)
			)
		);

	}//end guardFor()

	/**
	 * Seconds one run of this flow may take before it is stopped.
	 *
	 * Three layers, most specific first: the flow's own `limits.maxRuntimeMinutes`,
	 * then the instance's `flow_max_runtime_minutes`, then an hour. A flow that
	 * legitimately runs longer says so on itself rather than forcing the ceiling
	 * up for every flow on the instance.
	 *
	 * Zero at either layer means "no ceiling", for an operator running
	 * deliberately long imports who would rather see them finish than be killed.
	 *
	 * @param array $flow The resolved flow document being run.
	 *
	 * @return integer The budget in seconds, or 0 for unlimited.
	 *
	 * @spec openspec/specs/flow-stale-runs/spec.md
	 */
	private function runtimeBudgetSeconds(array $flow): int {
		$limits = (array)($flow['limits'] ?? []);
		if (array_key_exists('maxRuntimeMinutes', $limits) === true) {
			return (max(0, (int)$limits['maxRuntimeMinutes']) * 60);
		}

		$minutes = self::DEFAULT_MAX_RUNTIME_MINUTES;
		if ($this->appConfig !== null) {
			$minutes = (int)$this->appConfig->getValueString(
				'openregister',
				'flow_max_runtime_minutes',
				(string)self::DEFAULT_MAX_RUNTIME_MINUTES
			);
		}

		return (max(0, $minutes) * 60);
	}//end runtimeBudgetSeconds()
}//end class
