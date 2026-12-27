<?php

/**
 * Keeps the attempt count of a step that declares retry.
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

/**
 * Finds and clears the resume state a retry's attempts are counted on.
 *
 * Moved out of FlowEngine, which both walks share it with, so the engine stays
 * under phpmd's method limit.
 *
 * @spec openspec/changes/or-flow-engine/specs/flow-engine/spec.md
 */
final class FlowHopAttempts {
	/**
	 * The resume state a retry's attempts are counted on.
	 *
	 * The run service hands every walk the object. A single-stream walk
	 * started without one gets one when the failed step declares `retry`, so
	 * its count still travels with the context it returns; a step without
	 * `retry` leaves the context as it was. A stream walk's context is fixed,
	 * so without the object it cannot remember a retry and makes none.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The failed hop.
	 *
	 * @return FlowResumeState|null The state, or null when none is kept.
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowResumeState is a stateless helper over its arguments; there is nothing to inject.
	 * FlowStepRetry is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function state(FlowWalkHop|FlowStreamHop $hop): ?FlowResumeState {
		$pass = $hop->pass;
		$state = ($pass->context[FlowResumeState::CONTEXT_KEY] ?? null);
		if ($state instanceof FlowResumeState) {
			return $state;
		}

		$walk = $this->walkKeepingAttempts(hop: $hop);
		if ($walk !== null) {
			$state = FlowResumeState::fromArray(stored: $state);
			$walk->context[FlowResumeState::CONTEXT_KEY] = $state;
			return $state;
		}

		return null;
	}//end state()

	/**
	 * The single-stream pass that starts a resume state for this hop, because its step declares `retry`.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The failed hop.
	 *
	 * @return FlowWalkPass|null The pass, or null when the hop keeps no attempts.
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowStepRetry is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function walkKeepingAttempts(FlowWalkHop|FlowStreamHop $hop): ?FlowWalkPass {
		if ($hop->pass instanceof FlowWalkPass && FlowStepRetry::for(step: $hop->step) !== null) {
			return $hop->pass;
		}

		return null;
	}//end walkKeepingAttempts()

	/**
	 * Forget a step's failed attempts once it has completed.
	 *
	 * @param FlowWalkHop|FlowStreamHop $hop The completed hop.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-error-branch-and-step-retry/specs/flow-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowStepAttempts is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function forget(FlowWalkHop|FlowStreamHop $hop): void {
		$state = ($hop->pass->context[FlowResumeState::CONTEXT_KEY] ?? null);
		if ($state instanceof FlowResumeState) {
			FlowStepAttempts::clear(state: $state, step: $hop->name());
		}
	}//end forget()
}//end class
