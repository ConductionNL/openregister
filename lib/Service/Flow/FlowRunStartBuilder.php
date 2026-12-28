<?php

/**
 * Builds the engine's starting point for a pass: the guarded step dispatcher and the run's marking store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Split out of FlowRunService, so the dispatcher wiring (guard, acting identity, dry-run preview) lives in
 * one place for both the walk and a direct node invoke.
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

/**
 * The step dispatchers a run uses, and the start a walk begins from.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunStartBuilder {
	/**
	 * Constructor.
	 *
	 * @param FlowNodeRegistryInterface $registry The step types.
	 * @param FlowRunAsScope|null       $scope    The acting-identity scope, null when the container has none.
	 */
	public function __construct(
		private readonly FlowNodeRegistryInterface $registry,
		private readonly ?FlowRunAsScope $scope = null,
	) {
	}//end __construct()

	/**
	 * The guarded dispatcher that performs every step for real.
	 *
	 * @param FlowRunGuard $guard The run's liveness handle.
	 *
	 * @return RegistryStepDispatcher The dispatcher.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function dispatcherFor(FlowRunGuard $guard): RegistryStepDispatcher {
		return new RegistryStepDispatcher(registry: $this->registry, guard: $guard, scope: $this->scope);
	}//end dispatcherFor()

	/**
	 * The engine's starting point for a pass, dispatching through the run's guard.
	 *
	 * A run queued in dry-run mode dispatches through {@see PreviewStepDispatcher},
	 * which performs the reading steps through the same guarded dispatcher and
	 * simulates the writers.
	 *
	 * @param FlowRunPass  $pass  The run, its pinned flow document and subject.
	 * @param FlowRunGuard $guard The run's liveness handle.
	 *
	 * @return FlowRunStart The start, before its context and streams are attached.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function startFor(FlowRunPass $pass, FlowRunGuard $guard): FlowRunStart {
		return new FlowRunStart(
			flow: $pass->flow,
			store: new FlowRunMarkingStore(run: $pass->run),
			subject: $pass->subject,
			dispatcher: $this->dispatcherForRun(run: $pass->run, guard: $guard)
		);
	}//end startFor()

	/**
	 * The dispatcher for a run: the guarded one, wrapped in the preview for a dry run.
	 *
	 * @param FlowRun      $run   The run.
	 * @param FlowRunGuard $guard The run's liveness handle.
	 *
	 * @return FlowStepDispatcher The dispatcher.
	 */
	private function dispatcherForRun(FlowRun $run, FlowRunGuard $guard): FlowStepDispatcher {
		$dispatcher = $this->dispatcherFor(guard: $guard);
		if ((new FlowRunMode())->of(context: $run->getContext()) === FlowRunMode::DRY_RUN) {
			return new PreviewStepDispatcher(registry: $this->registry, performer: $dispatcher);
		}

		return $dispatcher;
	}//end dispatcherForRun()
}//end class
