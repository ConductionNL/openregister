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
use OCA\OpenRegister\Db\FlowRun;
use Symfony\Component\Workflow\Transition;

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
	 * The claim pass these limits describe.
	 *
	 * @return ClaimPass The owner token and the per-run stream cap.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
	 */
	public function claimPass(): ClaimPass {
		return new ClaimPass(owner: $this->owner, runCap: $this->runCap);
	}//end claimPass()

	/**
	 * The claim a firing needs: every place its transition touches.
	 *
	 * @param FlowRun    $run        The run being walked.
	 * @param string     $streamId   The stream that fires.
	 * @param Transition $transition The firing transition; it touches its froms and tos.
	 *
	 * @return FiringClaim The run, the stream, the transition and the places.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
	 */
	public function firingClaim(FlowRun $run, string $streamId, Transition $transition): FiringClaim {
		$places = array_map('strval', array_merge($transition->getFroms(), $transition->getTos()));

		return new FiringClaim(runUuid: (string)$run->getUuid(), streamId: $streamId, transition: $transition->getName(), places: $places);
	}//end firingClaim()

	/**
	 * A firing as this pass commits it.
	 *
	 * @param FlowFiring $firing The firing, as the engine describes it.
	 *
	 * @return FlowPassFiring The firing with this pass's owner token.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
	 */
	public function passFiring(FlowFiring $firing): FlowPassFiring {
		return new FlowPassFiring(firing: $firing, owner: $this->owner);
	}//end passFiring()

	/**
	 * The pass's last word, stamped now.
	 *
	 * @param bool        $enabled        Whether any transition is enabled on the committed marking.
	 * @param string|null $forcedTerminal A run-level terminal outcome, when the walk ended the run.
	 *
	 * @return FlowRunEnding The ending for this pass.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function ending(bool $enabled, ?string $forcedTerminal): FlowRunEnding {
		return new FlowRunEnding(owner: $this->owner, enabled: $enabled, forcedTerminal: $forcedTerminal, endedAt: new DateTime());
	}//end ending()
}//end class
