<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\Object\QuietWriteScope;

/**
 * Whether a flow run declared that its writes suppress events.
 *
 * A flow declares it for every run with `suppressEvents: true` on its trigger
 * step's config; one run declares it with `context.suppressEvents: true` when
 * it is started. Either way the run's token carries it, so the sub-flow runs
 * it starts (which copy the parent's token) and the later slices of a paused
 * run (which restore it) are quiet too. The step dispatcher asks quiet() and
 * runs the step inside a quiet write scope.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
class FlowQuietRun {
	/**
	 * The key on the step config, the run context and the token.
	 */
	public const KEY = 'suppressEvents';

	/**
	 * Carry a run context's declaration onto its token.
	 *
	 * @param array     $context The run's stored context.
	 * @param FlowToken $token   The run's token.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function fromRunContext(array $context, FlowToken $token): void {
		if (($context[self::KEY] ?? false) === true) {
			$token->set(key: self::KEY, value: true);
		}
	}//end fromRunContext()

	/**
	 * Carry a trigger step's declaration onto the token, then say whether the run is quiet.
	 *
	 * @param array $step  The step about to run.
	 * @param mixed $token The run's token, when the context carries one.
	 *
	 * @return bool True when the step's writes are to be quiet.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function quiet(array $step, mixed $token): bool {
		if ($token instanceof FlowToken === false) {
			return false;
		}

		// This relies on the walk dispatching the trigger step, a pass-through
		// node, through the step dispatcher before any step that writes; a
		// resumed slice restores the flag from the stored token instead.
		if (self::isTrigger(step: $step) === true && (((array)($step['config'] ?? []))[self::KEY] ?? false) === true) {
			$token->set(key: self::KEY, value: true);
		}

		return $token->get(key: self::KEY, default: false) === true;
	}//end quiet()

	/**
	 * Run a step's work, inside a quiet write scope when the run is quiet.
	 *
	 * @param array    $step    The step about to run.
	 * @param array    $context The run context; its token says whether the run is quiet.
	 * @param callable $work    The step's work.
	 *
	 * @return mixed What the work returned.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function around(array $step, array $context, callable $work): mixed {
		if ($this->quiet(step: $step, token: ($context[FlowToken::CONTEXT_KEY] ?? null)) === true) {
			return (new QuietWriteScope())->run(work: $work);
		}

		return $work();
	}//end around()

	/**
	 * Whether a step is a trigger: its node type names a trigger, such as `openregister.trigger-manual`.
	 *
	 * @param array $step The step.
	 *
	 * @return bool
	 */
	private static function isTrigger(array $step): bool {
		return preg_match('/(^|[.:\/])trigger([-.:]|$)/', trim((string)($step['type'] ?? ''))) === 1;
	}//end isTrigger()
}//end class
