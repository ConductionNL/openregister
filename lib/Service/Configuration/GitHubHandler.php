<?php

/**
 * OpenRegister GitHub Handler
 *
 * This file contains the GitHubHandler class for interacting with the GitHub API
 * to discover, fetch, and manage OpenRegister configurations stored in GitHub repositories.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubTokensInterface;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;

/**
 * Handler for GitHub API operations
 *
 * Provides methods for:
 * - Searching for OpenRegister configurations across GitHub
 * - Fetching file contents from repositories
 * - Listing branches
 * - Parsing and validating configuration files
 *
 * The work is done by GitHubRepositoryReader, GitHubPublisher, GitHubTokens,
 * GitHubIssueReader and GitHubIssueCreator; GitHubHandlerFactory builds them.
 *
 * @package OCA\OpenRegister\Service\Configuration
 */
class GitHubHandler implements GitHubClientInterface {

	/**
	 * Constructor.
	 *
	 * @param GitHubRepositoryReader $reader       Searches and reads configurations, branches, files and repositories.
	 * @param GitHubPublisher        $publisher    Publishes a configuration and reads a file's SHA.
	 * @param GitHubTokensInterface  $tokens       Stores, reads and checks a user's GitHub token.
	 * @param GitHubIssueReader      $issueReader  Lists a repository's issues.
	 * @param GitHubIssueCreator     $issueCreator Creates an issue.
	 */
	public function __construct(
		private readonly GitHubRepositoryReader $reader,
		private readonly GitHubPublisher $publisher,
		private readonly GitHubTokensInterface $tokens,
		private readonly GitHubIssueReader $issueReader,
		private readonly GitHubIssueCreator $issueCreator,
	) {
	}//end __construct()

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
	#[\Override]
	public function searchConfigurations(string $search, RepositorySearchPage $page): array {
		return $this->reader->searchConfigurations(search: $search, page: $page);
	}//end searchConfigurations()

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
	#[\Override]
	public function enrichConfigurationDetails(GitHubFileLocation $location): ?array {
		return $this->reader->enrichConfigurationDetails(location: $location);
	}//end enrichConfigurationDetails()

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
	#[\Override]
	public function getBranches(string $owner, string $repo): array {
		return $this->reader->getBranches(owner: $owner, repo: $repo);
	}//end getBranches()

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
	#[\Override]
	public function getFileContent(GitHubFileLocation $location): array {
		return $this->reader->getFileContent(location: $location);
	}//end getFileContent()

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
	#[\Override]
	public function listConfigurationFiles(GitHubFileLocation $directory): array {
		return $this->reader->listConfigurationFiles(directory: $directory);
	}//end listConfigurationFiles()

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
	#[\Override]
	public function getRepositories(int $page = 1, int $perPage = 100): array {
		return $this->reader->getRepositories(page: $page, perPage: $perPage);
	}//end getRepositories()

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
	#[\Override]
	public function getRepositoryInfo(string $owner, string $repo): array {
		return $this->reader->getRepositoryInfo(owner: $owner, repo: $repo);
	}//end getRepositoryInfo()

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
	#[\Override]
	public function publishConfiguration(GitHubFileLocation $location, GitHubFileWrite $write): array {
		return $this->publisher->publishConfiguration(location: $location, write: $write);
	}//end publishConfiguration()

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
	#[\Override]
	public function getFileSha(GitHubFileLocation $location): ?string {
		return $this->publisher->getFileSha(location: $location);
	}//end getFileSha()

	/**
	 * Get user-specific GitHub token
	 *
	 * @param string $userId The user ID
	 *
	 * @return null|string The token or null if not set
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function getUserToken(string $userId): ?string {
		return $this->tokens->getUserToken(userId: $userId);
	}//end getUserToken()

	/**
	 * Set user-specific GitHub token
	 *
	 * @param string|null $token The token to set, or null to clear
	 * @param string $userId The user ID
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function setUserToken(?string $token, string $userId): void {
		$this->tokens->setUserToken(token: $token, userId: $userId);
	}//end setUserToken()

	/**
	 * Validate GitHub token by making a test API request
	 *
	 * @param string|null $userId The user ID (optional, uses current user if not provided)
	 *
	 * @return bool True if token is valid, false otherwise
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function validateToken(?string $userId = null): bool {
		return $this->tokens->validateToken(userId: $userId);
	}//end validateToken()

	/**
	 * List GitHub Issues for a repository; see GitHubIssueReader::listIssues().
	 *
	 * @param GitHubIssueSelection $selection The repository, state, sort order, page size and labels.
	 *
	 * @return array{items: array, hint?: string, github_status?: int, reset_at?: string}
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-1
	 */
	#[\Override]
	public function listIssues(GitHubIssueSelection $selection): array {
		return $this->issueReader->listIssues(selection: $selection);
	}//end listIssues()

	/**
	 * Create a GitHub Issue on the named repository; see GitHubIssueCreator::createIssue().
	 *
	 * @param GitHubIssueSubmission $submission The repository, the submitting user and the optional spec reference.
	 * @param GitHubIssueText       $text       The issue title and body.
	 *
	 * @return array{number: int, html_url: string, state: string, specRef?: string, used_server_pat: bool}
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-2
	 */
	#[\Override]
	public function createIssue(GitHubIssueSubmission $submission, GitHubIssueText $text): array {
		return $this->issueCreator->createIssue(submission: $submission, text: $text);
	}//end createIssue()
}//end class
