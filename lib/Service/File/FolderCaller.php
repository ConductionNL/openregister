<?php

/**
 * Who is asking FolderManagementHandler: the user session and the group manager.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Who is asking FolderManagementHandler: the user session and the group manager.
 *
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
final readonly class FolderCaller {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IUserSession  $userSession  User session for user context.
	 * @param IGroupManager $groupManager Group manager for group operations.
	 */
	public function __construct(
		public IUserSession $userSession,
		public IGroupManager $groupManager,
	) {
	}//end __construct()
}//end class
