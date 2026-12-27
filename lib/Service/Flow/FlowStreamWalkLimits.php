<?php

/**
 * Who walks a run's streams, and how far one walk may go.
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
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;

/**
 * The pass's claim token and the limits of one stream walk.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
 */
final class FlowStreamWalkLimits {
	/**
	 * Bundle the limits.
	 *
	 * @param string      $owner      This pass's claim token.
	 * @param int|null    $runCap     The per-run stream cap; null for FlowConcurrency's default.
	 * @param string|null $onlyStream Restrict the walk to one stream (an in-request advance).
	 * @param int|null    $budget     Firings this walk may commit; null for unbounded (the ceiling still applies).
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function __construct(
		public readonly string $owner,
		public readonly ?int $runCap = null,
		public readonly ?string $onlyStream = null,
		public readonly ?int $budget = null,
	) {
	}//end __construct()

	/**
	 * The pass this walk claims places with: its owner token and the per-run stream cap.
	 *
	 * @return ClaimPass
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function claimPass(): ClaimPass {
		return new ClaimPass(owner: $this->owner, runCap: $this->runCap);
	}//end claimPass()

	/**
	 * A firing committed under this pass's owner token.
	 *
	 * @param FlowFiring $firing The firing, already placed on its stream.
	 *
	 * @return FlowPassFiring
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function passFiring(FlowFiring $firing): FlowPassFiring {
		return new FlowPassFiring(firing: $firing, owner: $this->owner);
	}//end passFiring()

	/**
	 * How this pass ends the run, stamped now.
	 *
	 * @param bool        $enabled        Whether any transition is still enabled.
	 * @param string|null $forcedTerminal A terminal status to force, or null.
	 *
	 * @return FlowRunEnding
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function ending(bool $enabled, ?string $forcedTerminal): FlowRunEnding {
		return new FlowRunEnding(owner: $this->owner, enabled: $enabled, forcedTerminal: $forcedTerminal, endedAt: new DateTime());
	}//end ending()
}//end class
