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
final readonly class HeldChangeFacts {

	/**
	 * Constructor.
	 *
	 * @param string      $chainKey The approval chain that holds the change.
	 * @param string      $draftKey The key of the pending change.
	 * @param string|null $actor    The submitter, or the rejecting reviewer.
	 * @param string|null $reason   The rejection comment, when given.
	 */
	public function __construct(
		public string $chainKey,
		public string $draftKey,
		public ?string $actor = null,
		public ?string $reason = null,
	) {
	}//end __construct()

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
