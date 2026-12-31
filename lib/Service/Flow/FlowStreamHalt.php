<?php

/**
 * FlowStreamHalt
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;

/**
 * The engine's word that one stream stops for this pass: which stream, the
 * claims it held, whether any transition is still enabled, and why.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
 */
final class FlowStreamHalt {

	/**
	 * Why the stream stopped.
	 *
	 * @var string|null
	 */
	private ?string $reason = null;

	/**
	 * The status the stream closes with: suspended unless it ends.
	 *
	 * @var string
	 */
	private string $status = FlowRun::STATUS_SUSPENDED;

	/**
	 * Constructor.
	 *
	 * @param string             $streamId The stream id.
	 * @param array<int, string> $claimed  The claims to release.
	 * @param bool               $enabled  Whether any transition is enabled afterwards.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function __construct(
		public readonly string $streamId,
		public readonly array $claimed,
		public readonly bool $enabled,
	) {

	}//end __construct()

	/**
	 * A copy carrying the reason the stream stopped.
	 *
	 * @param string|null $reason The reason.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function because(?string $reason): self {
		$copy = clone $this;
		$copy->reason = $reason;
		return $copy;
	}//end because()

	/**
	 * A copy that closes the stream with the given status.
	 *
	 * @param string $status FlowRun::STATUS_SUSPENDED to park, or one of FlowRun::TERMINAL.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function ending(string $status): self {
		$copy = clone $this;
		$copy->status = $status;
		return $copy;
	}//end ending()

	/**
	 * The status the stream closes with.
	 *
	 * @return string The status.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function status(): string {
		return $this->status;
	}//end status()

	/**
	 * Why the stream stopped.
	 *
	 * @return string|null The reason.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function reason(): ?string {
		return $this->reason;
	}//end reason()

	/**
	 * What the pass releases for this halt.
	 *
	 * @param string $owner The pass token.
	 *
	 * @return FlowStreamRelease The release.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
	 */
	public function releaseFor(string $owner): FlowStreamRelease {
		return new FlowStreamRelease(claimedPlaces: $this->claimed, owner: $owner, enabled: $this->enabled);
	}//end releaseFor()
}//end class
