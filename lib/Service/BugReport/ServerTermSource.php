<?php

/**
 * OpenRegister server term source
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

use OCP\IConfig;
use OCP\IUserManager;

/**
 * Where a log message's server-specific words come from: the names of a user
 * and the data directory.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
class ServerTermSource {

	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves display names to redact
	 * @param IConfig      $config      Holds the data directory
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The uid and display name of a user, as redaction names.
	 *
	 * @param string $uid The uid, '' for none
	 *
	 * @return list<string> The names
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function userNames(string $uid): array {
		if ($uid === '' || $uid === '--') {
			return [];
		}

		return array_values(array_filter([$uid, (string)$this->userManager->getDisplayName($uid)]));
	}//end userNames()

	/**
	 * The Nextcloud data directory.
	 *
	 * @return string The directory, '' when none is configured
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function dataDirectory(): string {
		return $this->config->getSystemValueString('datadirectory', '');
	}//end dataDirectory()
}//end class
