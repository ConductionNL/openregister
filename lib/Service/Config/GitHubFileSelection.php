<?php

/**
 * GitHubFileSelection — which files of a repository a package read wants, and its bounds.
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
 * The paths a package read wants (exact paths, and prefixes ending in `/`; [] wants every file) and its budget.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class GitHubFileSelection {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $paths  Exact paths, and prefixes ending in `/`; [] wants every file.
	 * @param GitHubFileBudget   $budget The most bytes and files the read may return.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $paths,
		public readonly GitHubFileBudget $budget,
	) {
	}//end __construct()
}//end class
