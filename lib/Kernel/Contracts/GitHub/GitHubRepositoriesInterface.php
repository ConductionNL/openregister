<?php

/**
 * GitHubRepositoriesInterface: Find repositories, their branches and their details.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\GitHub
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\GitHub;

use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;

/**
 * Find repositories, their branches and their details.
 *
 * One role of GitHubClientInterface, which extends every role.
 */
interface GitHubRepositoriesInterface {

	/**
	 * Get list of branches for a repository
	 *
	 * @param string $owner Repository owner
	 * @param string $repo Repository name
	 *
	 * @return (false|mixed|null)[][] List of branches with name and commit info
	 *
	 * @throws \Exception If API request fails
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return array<array{name: mixed, commit: mixed|null, protected: false|mixed}>
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getBranches(string $owner, string $repo): array;

	/**
	 * Get repositories that the authenticated user has access to
	 *
	 * @param int $page Page number (default: 1)
	 * @param int $perPage Items per page (default: 100, max: 100)
	 *
	 * @return (mixed|string)[][] List of repositories with name, full_name, owner, etc.
	 *
	 * @throws \Exception If API request fails
	 *
	 * @psalm-return array<
	 *     array{
	 *         id: mixed,
	 *         name: mixed,
	 *         full_name: mixed,
	 *         owner: mixed,
	 *         owner_type: mixed,
	 *         private: mixed,
	 *         description: ''|mixed,
	 *         default_branch: 'main'|mixed,
	 *         url: mixed,
	 *         api_url: mixed
	 *     }
	 * >
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getRepositories(int $page = 1, int $perPage = 100): array;

	/**
	 * Get repository information including default branch
	 *
	 * @param string $owner Repository owner
	 * @param string $repo Repository name
	 *
	 * @return (false|mixed|null|string)[] Repository info with default_branch
	 *
	 * @throws \Exception If API request fails
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return array{
	 *     id: mixed|null,
	 *     name: mixed|string,
	 *     full_name: mixed|string,
	 *     owner: mixed|string,
	 *     private: false|mixed,
	 *     description: ''|mixed,
	 *     default_branch: 'main'|mixed,
	 *     url: ''|mixed
	 * }
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getRepositoryInfo(string $owner, string $repo): array;

	/**
	 * Search for OpenRegister configurations on GitHub
	 *
	 * Uses GitHub Code Search API to find JSON files containing x-openregister property
	 *
	 * @param string               $search Search terms, possibly empty.
	 * @param RepositorySearchPage $page   The page and page size asked for.
	 *
	 * @return ((array|int|mixed|null|string)[][]|int|mixed)[]
	 *
	 * @throws \Exception If API request fails
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return array{total_count: 0|mixed,
	 *     results: list<array{branch: string, config: array,
	 *     description: ''|mixed, name: string,
	 *     organization: array{avatar_url: ''|mixed, name: string,
	 *     type: 'User'|mixed, url: ''|mixed}, owner: string, path: string,
	 *     raw_url: non-empty-string, repo: string, repository: mixed,
	 *     sha: null|string, stars: 0|mixed, url: mixed}>,
	 *     page: int, per_page: int}
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function searchConfigurations(string $search, RepositorySearchPage $page): array;
}//end interface
