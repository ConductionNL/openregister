<?php

/**
 * The signed-in reader as the read-rule resolver judges them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Builds the {@see ReadRuleCaller} of the current session: its user, groups and administrator flag.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class ReadRuleCallers {
	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The reader.
	 * @param IGroupManager $groupManager The reader's groups.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The signed-in reader, or an anonymous one without groups.
	 *
	 * @return ReadRuleCaller The reader.
	 */
	public function current(): ReadRuleCaller {
		$user = $this->userSession->getUser();
		$groups = [];
		if ($user !== null) {
			$groups = $this->groupManager->getUserGroupIds($user);
		}

		return new ReadRuleCaller(
			userId: $user?->getUID(),
			groups: $groups,
			administrator: AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user)
		);
	}//end current()
}//end class
