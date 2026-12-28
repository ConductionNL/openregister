<?php

/**
 * RepoCommitFiles — the files and the message of one commit.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

/**
 * What one commit writes: the repository files and the commit message, for
 * {@see RepoFilesPublish}.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class RepoCommitFiles {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $files   Repository path => file contents.
	 * @param string                $message The commit message.
	 */
	public function __construct(
		public readonly array $files,
		public readonly string $message,
	) {
	}//end __construct()
}//end class
