<?php

/**
 * OpenRegister change gate decision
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * What decides a held change and applies it: the chain's task sequence and the object write path.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
 */
final readonly class ChangeGateDecision {
	/**
	 * Bundle the services.
	 *
	 * @param ApprovalChainSequences|null    $sequences The chain's task sequence, started for each held change.
	 * @param ObjectOperationsInterface|null $objects   The object write path an approved change is applied through.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-approval-applies-the-change-and-rejection-discards-it
	 */
	public function __construct(
		public ?ApprovalChainSequences $sequences = null,
		public ?ObjectOperationsInterface $objects = null,
	) {
	}//end __construct()
}//end class
