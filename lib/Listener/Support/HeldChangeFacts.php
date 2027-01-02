<?php

/**
 * OpenRegister held change facts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

/**
 * What an audit entry says about a held change: who acted, in which chain, on which pending change, and why.
 *
 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
 */
final class HeldChangeFacts {

	/**
	 * The submitter, or the rejecting reviewer.
	 *
	 * @var string|null
	 */
	private ?string $actor = null;

	/**
	 * The rejection comment, when given.
	 *
	 * @var string|null
	 */
	private ?string $reason = null;

	/**
	 * Constructor.
	 *
	 * @param string $chainKey The approval chain that holds the change.
	 * @param string $draftKey The key of the pending change.
	 */
	public function __construct(
		public readonly string $chainKey,
		public readonly string $draftKey,
	) {
	}//end __construct()

	/**
	 * The facts with the person who acted.
	 *
	 * @param string|null $actor The submitter, or the rejecting reviewer.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function by(?string $actor): self {
		$copy        = clone $this;
		$copy->actor = $actor;

		return $copy;
	}//end by()

	/**
	 * The facts with the reason for a rejection.
	 *
	 * @param string|null $reason The rejection comment.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function because(?string $reason): self {
		$copy         = clone $this;
		$copy->reason = $reason;

		return $copy;
	}//end because()

	/**
	 * The facts as audit marks for an action.
	 *
	 * @param string $action `held` or `rejected`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
	 */
	public function marks(string $action): array {
		$marks = ['chain' => $this->chainKey, 'pendingChange' => $this->draftKey];
		if ($action === 'held') {
			return $marks + ['submittedBy' => $this->actor];
		}

		return $marks + ['rejectedBy' => $this->actor, 'reason' => $this->reason];
	}//end marks()
}//end class
