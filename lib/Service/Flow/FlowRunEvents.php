<?php

/**
 * Whether a flow run's writes suppress the events that tell people and other systems.
 *
 * A flow declares it on its trigger step (`config.suppressEvents: true`), so every
 * run of a reconcile or a backfill is quiet. One run declares it in its start
 * context (`context.suppressEvents: true` on `POST /api/flows/{id}/run`), so a
 * resync can run the regular poll quietly while its schedule keeps notifying.
 * The run carries the flag on its token: the slices of a paused run and the
 * sub-flow runs it starts inherit it.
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
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;

/**
 * Reads a run's `suppressEvents` declaration and carries it on the run's token.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
 */
final class FlowRunEvents {

	/**
	 * The key on a trigger step's config, a run's start context and the run's token.
	 *
	 * @var string
	 */
	public const KEY = 'suppressEvents';

	/**
	 * The type prefix of the steps that may declare it: the trigger steps.
	 *
	 * @var string
	 */
	public const TRIGGER_PREFIX = 'openregister.trigger-';

	/**
	 * Put the declaration on the run's token when the flow or the run makes it.
	 *
	 * Only ever sets it: a sub-flow whose own trigger does not declare it keeps
	 * the flag its parent run handed down.
	 *
	 * @param array $context The node context, holding the run's token.
	 * @param array $flow    The flow document the run walks.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
	 */
	public function seed(array $context, array $flow): void {
		$token = ($context[FlowToken::CONTEXT_KEY] ?? null);
		if ($token instanceof FlowToken === false) {
			return;
		}

		if (($context[self::KEY] ?? false) === true || $this->declaredBy(flow: $flow) === true) {
			$token->set(key: self::KEY, value: true);
		}
	}//end seed()

	/**
	 * Whether the run behind this node context suppresses events.
	 *
	 * @param array $context The node context.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
	 */
	public function suppressed(array $context): bool {
		if (($context[self::KEY] ?? false) === true) {
			return true;
		}

		$token = ($context[FlowToken::CONTEXT_KEY] ?? null);
		if ($token instanceof FlowToken === true) {
			return $token->get(key: self::KEY, default: false) === true;
		}

		return (((array)$token)[self::KEY] ?? false) === true;
	}//end suppressed()

	/**
	 * Run a step's node, inside the quiet-write scope when its run suppresses events.
	 *
	 * Applied around every node rather than in the object-write node, so that
	 * every write the step makes is quiet, including those a contributed node or
	 * a leaf app makes several calls deep.
	 *
	 * @param array    $context   The node context.
	 * @param callable $operation The node's execution.
	 *
	 * @return mixed What the node returned.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
	 */
	public function around(array $context, callable $operation): mixed {
		if ($this->suppressed(context: $context) === false) {
			return $operation();
		}

		return (new QuietWrites())->during(operation: $operation);
	}//end around()

	/**
	 * Whether the flow's trigger step declares `suppressEvents: true`.
	 *
	 * A trigger step is any `openregister.trigger-*` step.
	 *
	 * @param array $flow The flow document.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-runs/spec.md
	 */
	public function declaredBy(array $flow): bool {
		foreach ((array)($flow['nodes'] ?? []) as $node) {
			$type = (string)(((array)$node)['type'] ?? '');
			if (str_starts_with($type, self::TRIGGER_PREFIX) === false) {
				continue;
			}

			if (((((array)$node)['config'] ?? [])[self::KEY] ?? false) === true) {
				return true;
			}
		}

		return false;
	}//end declaredBy()
}//end class
