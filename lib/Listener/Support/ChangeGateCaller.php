<?php

/**
 * OpenRegister change gate caller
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

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Who submits a gated write, and the groups that may exempt them.
 *
 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
 */
final readonly class ChangeGateCaller {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession  $userSession The submitter.
	 * @param IGroupManager $groups      The submitter's groups, for the exemption.
	 *
	 * @spec openspec/changes/records-change-held-for-approval/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function __construct(
		public IUserSession $userSession,
		public IGroupManager $groups,
	) {
	}//end __construct()
}//end class
