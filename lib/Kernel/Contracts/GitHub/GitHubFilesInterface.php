<?php

/**
 * GitHubFilesInterface: Read, list and publish configuration files in a repository.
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

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite;

/**
 * Read, list and publish configuration files in a repository.
 *
 * One role of GitHubClientInterface, which extends every role.
 */
interface GitHubFilesInterface {

	/**
	 * Enrich configuration metadata by fetching actual file contents
	 *
	 * Uses raw.githubusercontent.com (doesn't count against API rate limit!)
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch of the configuration file.
	 *
	 * @return (mixed|null|string)[]|null Configuration details from file, or null if failed
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return array{
	 *     title: mixed|string,
	 *     description: ''|mixed,
	 *     version: 'v.unknown'|mixed,
	 *     app: mixed|null,
	 *     type: 'unknown'|mixed,
	 *     openregister: mixed|null
	 * }|null
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function enrichConfigurationDetails(GitHubFileLocation $location): ?array;

	/**
	 * Get file content from a repository
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch.
	 *
	 * @return array Decoded JSON content
	 * @throws \Exception If file cannot be fetched or parsed
	 *
	 * @since 0.2.10
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getFileContent(GitHubFileLocation $location): array;

	/**
	 * Get file SHA for a specific file (needed for updates)
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch.
	 *
	 * @return string|null File SHA or null if file doesn't exist
	 * @throws \Exception If API request fails
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getFileSha(GitHubFileLocation $location): ?string;

	/**
	 * List OpenRegister configuration files in a repository
	 *
	 * Searches for files matching naming conventions:
	 * - openregister.json
	 * - *.openregister.json
	 * - Files containing x-openregister property
	 *
	 * @param GitHubFileLocation $directory The repository, branch and directory to search ('' for the repository root).
	 *
	 * @return ((mixed|null|string)[]|mixed|null)[][]
	 *
	 * @throws \Exception If API request fails
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return list<array{config: array{app: mixed|null,
	 *     description: ''|mixed, title: mixed|string, type: 'manual'|mixed,
	 *     version: '1.0.0'|mixed}, path: mixed, sha: mixed|null,
	 *     url: mixed|null}>
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function listConfigurationFiles(GitHubFileLocation $directory): array;

	/**
	 * Publish a configuration file to GitHub
	 *
	 * Creates or updates a file in the specified repository, branch, and path.
	 * Uses the GitHub Contents API which requires the file SHA for updates.
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch to write.
	 * @param GitHubFileWrite    $write    The content, commit message and, for an update, the current file SHA.
	 *
	 * @return (mixed|null|true)[] Response with commit SHA, file SHA, and commit info
	 *
	 * @throws \Exception If publish fails
	 *
	 * @psalm-return array{
	 *     success: true, commit_sha: mixed|null, file_sha: mixed|null,
	 *     commit_url: mixed|null, file_url: mixed|null
	 * }
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function publishConfiguration(GitHubFileLocation $location, GitHubFileWrite $write): array;
}//end interface
