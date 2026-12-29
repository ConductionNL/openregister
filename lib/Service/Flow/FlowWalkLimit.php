<?php

/**
 * The number of node executions one run of a flow may take: the flow's own
 * `limits.maxNodes` when it sets a lower one, else the engine's ceiling.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The walk limit of one run.
 *
 * A flow that declares `limits.maxNodes` below the engine's ceiling stops at
 * its own limit. A flow that declares none, zero, a negative or a non-numeric
 * value, or one at or above the ceiling, keeps the engine's ceiling. A flow
 * can lower the bound but never raise it.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowWalkLimit {

	/**
	 * The most node executions the run may take.
	 *
	 * @var integer
	 */
	public readonly int $ceiling;

	/**
	 * Whether the ceiling is the flow's own `limits.maxNodes`.
	 *
	 * @var boolean
	 */
	public readonly bool $declared;

	/**
	 * Read the flow's limit against the engine's ceiling.
	 *
	 * @param array   $flow          The flow document.
	 * @param integer $engineCeiling The engine's own ceiling.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function __construct(array $flow, int $engineCeiling) {
		$asked = 0;
		$limits = ($flow['limits'] ?? []);
		if (is_array($limits) === true && is_numeric($limits['maxNodes'] ?? null) === true) {
			$asked = (int) $limits['maxNodes'];
		}

		$declared = ($asked > 0 && $asked < $engineCeiling);
		$ceiling  = $engineCeiling;
		if ($declared === true) {
			$ceiling = $asked;
		}

		$this->declared = $declared;
		$this->ceiling  = $ceiling;
	}//end __construct()

	/**
	 * Whether a run that has taken this many node executions is past the limit.
	 *
	 * @param integer $executions The node executions so far, the one about to run included.
	 *
	 * @return boolean True when the run must stop.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function exceededBy(int $executions): bool {
		return $executions > $this->ceiling;
	}//end exceededBy()

	/**
	 * The run's error when the limit stopped it, naming which limit.
	 *
	 * @return string The error.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function error(): string {
		if ($this->declared === true) {
			return sprintf('Flow stopped at its limit of %d node executions (limits.maxNodes).', $this->ceiling);
		}

		return sprintf('Flow did not settle within %d transitions; it may contain an unbounded loop.', $this->ceiling);
	}//end error()
}//end class
