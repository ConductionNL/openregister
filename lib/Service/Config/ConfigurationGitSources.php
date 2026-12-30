<?php

/**
 * OpenRegister configuration git sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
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

namespace OCA\OpenRegister\Service\Config;

use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubFilesInterface;
use OCA\OpenRegister\Service\Configuration\GitLabFileReaderInterface;

/**
 * The two git hosts a configuration can be fetched from, wired by DI autowiring.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ConfigurationGitSources {
	/**
	 * Bundle the git hosts.
	 *
	 * @param GitHubFilesInterface   $github GitHub service.
	 * @param GitLabFileReaderInterface $gitlab GitLab project and file reads.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly GitHubFilesInterface $github,
		public readonly GitLabFileReaderInterface $gitlab,
	) {
	}//end __construct()
}//end class
