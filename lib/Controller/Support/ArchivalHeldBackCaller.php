<?php

/**
 * OpenRegister archival held back caller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Who asks the held-back records API, and whether they may.
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md
 */
final class ArchivalHeldBackCaller {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession  $userSession  Who is asking.
	 * @param IGroupManager $groupManager Whether they may.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groupManager,
	) {
	}//end __construct()
}//end class
