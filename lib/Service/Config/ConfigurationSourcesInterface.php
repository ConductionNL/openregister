<?php

/**
 * ConfigurationSourcesInterface: one role of ConfigurationServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCA\OpenRegister\Service\Configuration\CacheHandler;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;

/**
 * Where configurations come from: search GitHub and GitLab, and the handlers behind them and the cache.
 *
 * A role of {@see \OCA\OpenRegister\Service\ConfigurationServiceInterface}, which extends it.
 */
interface ConfigurationSourcesInterface {

	/**
	 * Search GitHub for OpenRegister configurations
	 *
	 * Delegates to GitHubHandler.
	 *
	 * @param string $search Search terms
	 * @param int $page Page number
	 * @param int $perPage Results per page
	 *
	 * @throws \Exception If search fails
	 *
	 * @return array Search results with total count, results array, page, and per_page.
	 *
	 * @spec exclude Facade plumbing: thin delegation to GitHubHandler::searchConfigurations, no standalone behavioral contract.
	 */
	public function searchGitHub(string $search = '', int $page = 1, int $perPage = 30): array;

	/**
	 * Search GitLab for OpenRegister configurations
	 *
	 * Delegates to GitLabHandler.
	 *
	 * @param string $search Search terms
	 * @param int $page Page number
	 * @param int $perPage Results per page
	 *
	 * @throws \Exception If search fails
	 *
	 * @return array Search results with total count, results array, page, and per_page.
	 *
	 * @spec exclude Facade plumbing: thin delegation to GitLabHandler::searchConfigurations, no standalone behavioral contract.
	 */
	public function searchGitLab(string $search = '', int $page = 1, int $perPage = 30): array;

	/**
	 * Get GitHubHandler for direct access
	 *
	 * @return GitHubHandler The GitHub handler
	 */
	public function getGitHubHandler(): GitHubHandler;

	/**
	 * Get GitLabHandler for direct access
	 *
	 * @return GitLabHandler The GitLab handler
	 */
	public function getGitLabHandler(): GitLabHandler;

	/**
	 * Get CacheHandler for direct access
	 *
	 * @return CacheHandler The cache handler
	 */
	public function getCacheHandler(): CacheHandler;
}//end interface
