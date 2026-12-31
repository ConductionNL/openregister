<?php

/**
 * Runs one hop's step: the attribution frame around it, the oversight check and the dispatch.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Runs one hop's step: the attribution frame around it, the oversight check and the dispatch.
 *
 * Shared by the single in-memory walk in FlowEngine and the stream walk in FlowStreamPassWalker,
 * so both number, check and dispatch a step the same way.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowHopDispatch {

	/**
	 * Constructor.
	 *
	 * @param FlowEngineServices $services The engine's services; the run context frames the hop.
	 * @param FlowHopGuards      $guards   The oversight check run before the step.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly FlowEngineServices $services,
		private readonly FlowHopGuards $guards,
	) {
	}//end __construct()

	/**
	 * Open an attribution frame for the hop about to run.
	 *
	 * Split out of run() so the walk reads as the walk. The arithmetic is the
	 * part worth keeping together: the step number is the run's sequence BASE
	 * plus this hop's index in the segment log, and `recordSteps()` numbers the
	 * same entries from the same base in the same order — so an attributed audit
	 * row and its FlowRunStep row carry the same number. Deriving it from a
	 * dispatch counter instead desynchronises the moment a step is PINNED, since
	 * a pin logs an entry without ever reaching the dispatcher.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop about to run; its index is the length of the pass's log.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function enterHop(FlowWalkHop|FlowStreamHop $hop): void {
		$context = $hop->pass->context;
		$this->services->runContext?->push(
			frame: new FlowRunFrame(
				runUuid: ($context[FlowRunContextInterface::CONTEXT_RUN] ?? null),
				nodeId: $hop->name(),
				sequence: ((int)($context[FlowRunContextInterface::CONTEXT_BASE] ?? 0) + count($hop->pass->log))
			)
		);
	}//end enterHop()

	/**
	 * Check oversight for a hop, dispatch its step, take what it produced as the hop's items and
	 * forget its failed attempts. Runs inside the hop's attribution frame.
	 *
	 * OVERSIGHT, per firing, inside the claim — never hoisted per pass, never
	 * cached. A refusal ends the RUN, not the branch.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The hop.
	 *
	 * @return array The hop's completed log entry.
	 *
	 * @throws FlowStop       When oversight refuses the hop or the step stops the run.
	 * @throws FlowSuspension When the step suspends the run.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function dispatchStep(FlowWalkHop|FlowStreamHop $hop): array {
		$this->guards->assertOversightAllows(hop: $hop);

		$constants = new FlowRunConstants();
		$itemsIn = $constants->view(items: $hop->itemsIn, constants: $constants->of(context: $hop->pass->context));
		$produced = $hop->pass->dispatcher->dispatch(step: $hop->step, items: $itemsIn, context: $hop->pass->context);
		$hop->pass->items = $constants->settle(
			step: $hop->step,
			carried: ['items' => FlowItems::normalise(value: $produced), 'context' => $hop->pass->context]
		);
		$entry = $hop->completedEntry();
		FlowHopAttempts::forgetAttempts(hop: $hop);

		return $entry;
	}//end dispatchStep()

	/**
	 * Close the attribution frame enterHop() opened.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function leaveHop(): void {
		$this->services->runContext?->pop();
	}//end leaveHop()
}//end class
