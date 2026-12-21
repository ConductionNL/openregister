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

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Kernel\Contracts\GitHubClientInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;
use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Handler for GitHub API operations
 *
 * Provides methods for:
 * - Searching for OpenRegister configurations across GitHub
 * - Fetching file contents from repositories
 * - Listing branches
 * - Parsing and validating configuration files
 *
 * @package OCA\OpenRegister\Service\Configuration
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */
class GitHubHandler implements GitHubClientInterface {
	/**
	 * The tag every GitHub log message starts with.
	 */
	private const LOG_TAG = '[GitHubHandler] ';

	/**
	 * The shared API transport.
	 *
	 * @var GitHubRequests
	 */
	private readonly GitHubRequests $requests;

	/**
	 * Configuration search and enrichment.
	 *
	 * @var GitHubConfigurationSearch
	 */
	private readonly GitHubConfigurationSearch $search;

	/**
	 * Configuration publishing.
	 *
	 * @var GitHubPublisher
	 */
	private readonly GitHubPublisher $publisher;

	/**
	 * The per-user tokens and token validation.
	 *
	 * @var GitHubTokens
	 */
	private readonly GitHubTokens $tokens;

	/**
	 * Issue submissions.
	 *
	 * @var GitHubIssueTracker
	 */
	private readonly GitHubIssueTracker $issues;

	/**
	 * Issue reads.
	 *
	 * @var GitHubIssueReader
	 */
	private readonly GitHubIssueReader $reader;

	/**
	 * GitHubHandler constructor
	 *
	 * @param IClient $client HTTP client (built by the DI factory in
	 *                        Application.php via IClientService::newClient)
	 * @param IAppConfig $appConfig App-level configuration service
	 * @param IConfig $config Per-user configuration service
	 * @param ICacheFactory $cacheFactory Cache factory
	 * @param AttributionFormatter $attributionFormatter Server-PAT attribution helper
	 * @param LoggerInterface $logger Logger instance
	 */
	public function __construct(
		IClient $client,
		private readonly IAppConfig $appConfig,
		IConfig $config,
		ICacheFactory $cacheFactory,
		AttributionFormatter $attributionFormatter,
		private readonly LoggerInterface $logger,
	) {
		$this->requests = new GitHubRequests(client: $client, appConfig: $appConfig, logger: $logger);
		$cache = $cacheFactory->createDistributed('openregister_github_configs');
		$this->search = new GitHubConfigurationSearch(client: $client, appConfig: $appConfig, requests: $this->requests, cache: $cache, logger: $logger);
		$this->publisher = new GitHubPublisher(client: $client, requests: $this->requests, logger: $logger);
		$this->tokens = new GitHubTokens(client: $client, appConfig: $appConfig, config: $config, requests: $this->requests, logger: $logger);
		$this->issues = new GitHubIssueTracker(
			client: $client,
			tokens: $this->tokens,
			attributionFormatter: $attributionFormatter,
			requests: $this->requests,
			logger: $logger
		);
		$this->reader = new GitHubIssueReader(client: $client, appConfig: $appConfig);
	}//end __construct()

	/**
	 * The log context every GitHub log line starts with, then the line's own keys.
	 *
	 * @param array<string, mixed> $extra The line's own keys.
	 *
	 * @return array<string, mixed>
	 */
	private static function logContext(array $extra = []): array {
		return ['file' => __FILE__, 'line' => __LINE__] + $extra;
	}//end logContext()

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
		$where = ['owner' => $owner, 'repo' => $repo];
		try {
			$this->logger->info(message: self::LOG_TAG.'Fetching branches from GitHub', context: self::logContext(extra: $where));
			$branches = $this->requests->getJson(url: GitHubRequests::API_BASE."/repos/{$owner}/{$repo}/branches");

			return array_map(self::branchSummary(...), $branches);
		} catch (GuzzleException $e) {
			throw $this->requests->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'get branches', context: $where));
		}
	}//end getBranches()

	/**
	 * One branch in the standardized format.
	 *
	 * @param array<string, mixed> $branch The branch from the API.
	 *
	 * @return array{name: mixed, commit: mixed, protected: mixed}
	 */
	private static function branchSummary(array $branch): array {
		return [
			'name' => $branch['name'],
			'commit' => $branch['commit']['sha'] ?? null,
			'protected' => $branch['protected'] ?? false,
		];
	}//end branchSummary()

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
		$where = ['owner' => $location->owner, 'repo' => $location->repo, 'path' => $location->path, 'branch' => $location->branch];
		try {
			$this->logger->info(message: self::LOG_TAG.'Fetching file from GitHub', context: self::logContext(extra: $where));
			$url = GitHubRequests::API_BASE."/repos/{$location->owner}/{$location->repo}/contents/{$location->path}";
			$data = $this->requests->getJson(url: $url, options: ['query' => ['ref' => $location->branch]]);

			return self::decodedContent(data: $data);
		} catch (GuzzleException $e) {
			throw $this->requests->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'get file content', context: $where));
		}
	}//end getFileContent()

	/**
	 * The JSON document inside a Contents API response.
	 *
	 * @param mixed $data The decoded Contents API response.
	 *
	 * @return mixed The decoded document.
	 *
	 * @throws Exception When the response has no content or the content is not JSON.
	 */
	private static function decodedContent(mixed $data): mixed {
		if (($data['content'] ?? null) === null) {
			throw new Exception('No content found in file');
		}

		$json = json_decode(base64_decode($data['content']), true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			throw new Exception('Invalid JSON in file: '.json_last_error_msg());
		}

		return $json;
	}//end decodedContent()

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
		$where = ['owner' => $directory->owner, 'repo' => $directory->repo, 'branch' => $directory->branch];
		try {
			$this->logger->info(
				message: self::LOG_TAG.'Listing configuration files from GitHub',
				context: self::logContext(extra: $where + ['path' => $directory->path])
			);
			$searchQuery = "repo:{$directory->repoPath()} filename:openregister.json OR filename:*.openregister.json extension:json";
			$data = $this->requests->getJson(url: GitHubRequests::API_BASE.'/search/code', options: ['query' => ['q' => $searchQuery]]);

			return $this->configurationFileEntries(items: $data['items'] ?? [], directory: $directory);
		} catch (GuzzleException $e) {
			throw $this->requests->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'list files', context: $where));
		}
	}//end listConfigurationFiles()

	/**
	 * The search hits that are valid configuration files, as file entries.
	 *
	 * @param array<int, array<string, mixed>> $items     The Code Search items.
	 * @param GitHubFileLocation               $directory The repository and branch.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function configurationFileEntries(array $items, GitHubFileLocation $directory): array {
		$files = [];
		foreach ($items as $item) {
			$configData = $this->parseConfigurationFile(
				location: new GitHubFileLocation(owner: $directory->owner, repo: $directory->repo, path: $item['path'], branch: $directory->branch)
			);
			if ($configData !== null) {
				$files[] = self::configurationFileEntry(item: $item, configData: $configData);
			}
		}

		return $files;
	}//end configurationFileEntries()

	/**
	 * One configuration file entry: where it is and what it says about itself.
	 *
	 * @param array<string, mixed> $item       The Code Search item.
	 * @param array<string, mixed> $configData The parsed configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function configurationFileEntry(array $item, array $configData): array {
		$info = $configData['info'] ?? [];
		$xReg = $configData['x-openregister'] ?? [];
		return [
			'path' => $item['path'], 'sha' => $item['sha'] ?? null, 'url' => $item['html_url'] ?? null,
			'config' => [
				'title' => $info['title'] ?? $xReg['title'] ?? basename($item['path']),
				'description' => $info['description'] ?? $xReg['description'] ?? '',
				'version' => $info['version'] ?? $xReg['version'] ?? '1.0.0',
				'app' => $xReg['app'] ?? null,
				'type' => $xReg['type'] ?? 'manual',
			],
		];
	}//end configurationFileEntry()

	/**
	 * Parse and validate a configuration file
	 *
	 * @param GitHubFileLocation $location The file.
	 *
	 * @return array|null Parsed configuration or null if invalid
	 *
	 * @since 0.2.10
	 *
	 * @psalm-return array{openapi: mixed, 'x-openregister': mixed,...}|null
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function parseConfigurationFile(GitHubFileLocation $location): ?array {
		$path = $location->path;
		try {
			$content = $this->getFileContent(location: $location);
		} catch (Exception $e) {
			$context = self::logContext(extra: ['path' => $path, 'error' => $e->getMessage()]);
			$this->logger->debug(message: self::LOG_TAG.'Failed to parse configuration file', context: $context);
			return null;
		}

		// Validate that it's a valid OpenRegister configuration.
		if (isset($content['openapi']) === false || isset($content['x-openregister']) === false) {
			$message = 'File does not contain required OpenRegister structure';
			$this->logger->debug(message: self::LOG_TAG.$message, context: self::logContext(extra: ['path' => $path]));
			return null;
		}

		return $content;
	}//end parseConfigurationFile()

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
		$token = $this->appConfig->getValueString('openregister', 'github_api_token', '');
		if (empty($token) === true) {
			$message = 'GitHub API token not configured - returning empty repositories list';
			$this->logger->info(message: self::LOG_TAG.$message, context: self::logContext());
			return [];
		}

		try {
			return $this->fetchRepositories(page: $page, perPage: $perPage);
		} catch (GuzzleException $e) {
			return $this->repositoriesFailure(exception: $e);
		}
	}//end getRepositories()

	/**
	 * Fetch one page of the user's repositories.
	 *
	 * @param int $page    Page number.
	 * @param int $perPage Items per page; GitHub caps it at 100.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws GuzzleException If the request fails.
	 */
	private function fetchRepositories(int $page, int $perPage): array {
		$context = self::logContext(extra: ['page' => $page, 'per_page' => $perPage]);
		$this->logger->info(message: self::LOG_TAG.'Fetching repositories from GitHub', context: $context);
		// Type all, owner or member; GitHub's page size max is 100.
		$query = ['type' => 'all', 'sort' => 'updated', 'direction' => 'desc', 'page' => $page, 'per_page' => min($perPage, 100)];
		$repos = $this->requests->getJson(url: GitHubRequests::API_BASE.'/user/repos', options: ['query' => $query]);

		return array_map(self::repositorySummary(...), $repos);
	}//end fetchRepositories()

	/**
	 * One repository of the user's list.
	 *
	 * @param array<string, mixed> $repo The repository from the API.
	 *
	 * @return array<string, mixed>
	 */
	private static function repositorySummary(array $repo): array {
		return [
			'id' => $repo['id'],
			'name' => $repo['name'],
			'full_name' => $repo['full_name'],
			'owner' => $repo['owner']['login'],
			// User or Organization.
			'owner_type' => $repo['owner']['type'],
			'private' => $repo['private'],
			'description' => $repo['description'] ?? '',
			'default_branch' => $repo['default_branch'] ?? 'main',
			'url' => $repo['html_url'],
			'api_url' => $repo['url'],
		];
	}//end repositorySummary()

	/**
	 * Handle a failed repository listing.
	 *
	 * A 401 means the configured token is not accepted: logged, and the list is empty
	 * instead of an error. Anything else is logged and rethrown.
	 *
	 * @param GuzzleException $exception The client failure.
	 *
	 * @return array An empty list for a 401.
	 *
	 * @throws Exception For every other failure.
	 */
	private function repositoriesFailure(GuzzleException $exception): array {
		$statusCode = $this->requests->statusOf(exception: $exception);
		if ($statusCode === 401) {
			$this->logger->info(
				message: self::LOG_TAG.'GitHub API auth failed or not configured - returning empty list',
				context: self::logContext(extra: ['status_code' => $statusCode, 'has_token' => true])
			);
			return [];
		}

		$this->logger->error(
			message: self::LOG_TAG.'GitHub API get repositories failed',
			context: self::logContext(extra: ['error' => $exception->getMessage(), 'status_code' => $statusCode])
		);
		throw new Exception('Failed to fetch repositories: '.$exception->getMessage());
	}//end repositoriesFailure()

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
		try {
			$repoData = $this->requests->getJson(url: GitHubRequests::API_BASE."/repos/{$owner}/{$repo}");
		} catch (GuzzleException $e) {
			$where = ['owner' => $owner, 'repo' => $repo];
			throw $this->requests->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'get repository info', context: $where));
		}

		return [
			'id' => $repoData['id'] ?? null, 'name' => $repoData['name'] ?? $repo, 'full_name' => $repoData['full_name'] ?? "{$owner}/{$repo}",
			'owner' => $repoData['owner']['login'] ?? $owner, 'private' => $repoData['private'] ?? false,
			'description' => $repoData['description'] ?? '',
			'default_branch' => $repoData['default_branch'] ?? 'main',
			'url' => $repoData['html_url'] ?? '',
		];
	}//end getRepositoryInfo()

	/**
	 * Search for OpenRegister configurations on GitHub (code search, each hit enriched).
	 *
	 * @param string               $search Search terms, possibly empty.
	 * @param RepositorySearchPage $page   The page and page size asked for.
	 *
	 * @return array
	 *
	 * @throws Exception If the API request fails
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function searchConfigurations(string $search, RepositorySearchPage $page): array {
		return $this->search->searchConfigurations(search: $search, page: $page);
	}//end searchConfigurations()

	/**
	 * Fetch a configuration file and return its x-openregister metadata.
	 *
	 * @param GitHubFileLocation $location The file.
	 *
	 * @return null|array
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function enrichConfigurationDetails(GitHubFileLocation $location): ?array {
		return $this->search->enrichConfigurationDetails(location: $location);
	}//end enrichConfigurationDetails()

	/**
	 * Create or update a configuration file in a repository.
	 *
	 * @param GitHubFileLocation $location The file.
	 * @param GitHubFileWrite    $write    Content, message and the sha of the version it replaces.
	 *
	 * @return array
	 *
	 * @throws Exception If publishing fails
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function publishConfiguration(GitHubFileLocation $location, GitHubFileWrite $write): array {
		return $this->publisher->publishConfiguration(location: $location, write: $write);
	}//end publishConfiguration()

	/**
	 * The sha of a file, or null when it does not exist yet.
	 *
	 * @param GitHubFileLocation $location The file.
	 *
	 * @return null|string
	 *
	 * @throws Exception If the request fails for another reason
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function getFileSha(GitHubFileLocation $location): ?string {
		return $this->publisher->getFileSha(location: $location);
	}//end getFileSha()

	/**
	 * A user's personal GitHub token, or null when none is set.
	 *
	 * @param string $userId The user.
	 *
	 * @return null|string
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function getUserToken(string $userId): ?string {
		return $this->tokens->getUserToken(userId: $userId);
	}//end getUserToken()

	/**
	 * Store or (with null) remove a user's personal GitHub token.
	 *
	 * @param string|null $token  The token, or null to remove it.
	 * @param string      $userId The user.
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
	 * Whether GitHub accepts the user's token, or the server token without a user.
	 *
	 * @param string|null $userId The user, or null for the server token.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function validateToken(?string $userId = null): bool {
		return $this->tokens->validateToken(userId: $userId);
	}//end validateToken()

	/**
	 * List a repository's issues (pull requests skipped), per label when several are asked.
	 *
	 * @param GitHubIssueSelection $selection Repository, state, sort, page size and labels.
	 *
	 * @return array
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function listIssues(GitHubIssueSelection $selection): array {
		return $this->reader->listIssues(selection: $selection);
	}//end listIssues()

	/**
	 * File an issue with the user's token, or with the server token and an attribution line.
	 *
	 * @param GitHubIssueSubmission $submission Where and on whose behalf.
	 * @param GitHubIssueText       $text       Title and body.
	 *
	 * @return array
	 *
	 * @throws RuntimeException When no token is configured
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	#[\Override]
	public function createIssue(GitHubIssueSubmission $submission, GitHubIssueText $text): array {
		return $this->issues->createIssue(submission: $submission, text: $text);
	}//end createIssue()
}//end class
