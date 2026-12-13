<?php

/**
 * OpenRegister FederatedConfigRepoTools
 *
 * The repository reader and tree committer federated config sharing uses, when injected.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

/**
 * The repository reader and tree committer federated config sharing uses, when injected.
 *
 * Either left null is built from the service's transport on first use.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigRepoTools {
	/**
	 * Bundle the tools.
	 *
	 * @param GitHubRepoReader|null    $repoReader    Reads packages out of repositories; built from the transport when null.
	 * @param GitHubTreeCommitter|null $treeCommitter Commits many files at once; built from the transport when null.
	 */
	public function __construct(
		public readonly ?GitHubRepoReader $repoReader = null,
		public readonly ?GitHubTreeCommitter $treeCommitter = null,
	) {
	}//end __construct()
}//end class
