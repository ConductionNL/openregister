<?php

/**
 * GitHubFileBudget — the bounds of one package read: its bytes and its files.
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
 * The most bytes the files of a package read may hold together, and the most files a file-by-file read fetches.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class GitHubFileBudget {

	/**
	 * Constructor.
	 *
	 * @param int $maxBytes The most bytes the files may hold together.
	 * @param int $maxFiles The most files a file-by-file read fetches.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly int $maxBytes,
		public readonly int $maxFiles,
	) {
	}//end __construct()
}//end class
