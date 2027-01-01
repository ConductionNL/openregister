<?php

/**
 * OpenRegister GitHub configuration reader
 *
 * Searches GitHub for configurations and reads branches, files and repositories.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use OCP\Http\Client\IClient;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;

/**
 * Reads configurations, branches, files and repositories from GitHub.
 *
 * Split from GitHubHandler, which delegates its read methods here.
 *
 * @spec openspec/specs/configuration-import/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Carried over from GitHubHandler.
 */
final class GitHubRepositoryReader
{
	/**
	 * The tag every GitHub log message starts with.
	 */
	private const LOG_TAG = '[GitHubHandler] ';

	/**
	 * User-facing messages for API failures whose status alone decides the message.
	 */
	private const STATUS_MESSAGES = [
		401 => 'GitHub API authentication failed. Please check your API token in Settings or remove it to use '
			.'unauthenticated access (60 requests/hour limit).',
		404 => 'Repository or resource not found on GitHub. Please check the repository exists and is public.',
		422 => 'Invalid search query. Please try different search terms.',
		500 => 'GitHub API is temporarily unavailable. Please try again in a few minutes.',
		503 => 'GitHub API is temporarily unavailable. Please try again in a few minutes.',
	];

	/**
	 * The exception message of a failed request, before the failure's own message, by action.
	 */
	private const FAILURE_PREFIXES = [
		'get branches' => 'Failed to fetch branches: ',
		'get file content' => 'Failed to fetch file: ',
		'list files' => 'Failed to list configuration files: ',
		'get repository info' => 'Failed to fetch repository info: ',
	];

	/**
	 * Reads a configuration's details, through the cache.
	 *
	 * @var GitHubConfigDetails
	 */
	private readonly GitHubConfigDetails $details;

	/**
	 * Constructor.
	 *
	 * @param IClient          $client       HTTP client.
	 * @param GitHubTokens     $tokens       The API request headers.
	 * @param ICacheFactory    $cacheFactory Cache factory, for the enriched configuration details.
	 * @param LoggerInterface  $logger       Logger.
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly GitHubTokens $tokens,
		ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
		$this->details = new GitHubConfigDetails(client: $client, cacheFactory: $cacheFactory, logger: $logger);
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
	 * GET a GitHub API URL with the API headers and decode the JSON body.
	 *
	 * @param string               $url     The URL.
	 * @param array<string, mixed> $options Request options; the headers are added last.
	 *
	 * @return mixed The decoded body.
	 *
	 * @throws GuzzleException If the request fails.
	 */
	private function getJson(string $url, array $options = []): mixed {
		$response = $this->client->request('GET', $url, $options + ['headers' => $this->tokens->headers()]);
		return json_decode($response->getBody(), true);
	}//end getJson()

	/**
	 * Log a failed API request and turn it into an exception for the caller.
	 *
	 * @param GuzzleException   $exception The request failure.
	 * @param RepositoryApiCall $call      What failed and the request's log keys, logged after the error.
	 *
	 * @return Exception
	 */
	private function requestFailure(GuzzleException $exception, RepositoryApiCall $call): Exception {
		$this->logger->error(
			message: self::LOG_TAG."GitHub API {$call->action} failed",
			context: self::logContext(extra: ['error' => $exception->getMessage()] + $call->context)
		);
		return new Exception(self::FAILURE_PREFIXES[$call->action].$exception->getMessage());
	}//end requestFailure()

	/**
	 * The HTTP status of a failed request, or null when there was no response.
	 *
	 * @param GuzzleException $exception The request failure.
	 *
	 * @return int|null
	 */
	private static function statusOf(GuzzleException $exception): ?int {
		if ($exception instanceof RequestException && $exception->hasResponse() === true) {
			return $exception->getResponse()->getStatusCode();
		}

		return null;
	}//end statusOf()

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
	public function searchConfigurations(string $search, RepositorySearchPage $page): array {
		try {
			// One Code Search call per request: search directly for the
			// `x-openregister` property in JSON files, so the results are
			// actual configuration files.
			$this->logger->info(
				message: self::LOG_TAG.'Searching for OpenRegister configurations',
				context: self::logContext(extra: ['search_terms' => $search, 'page' => $page->page, 'per_page' => $page->perPage])
			);

			// GitHub max is 100.
			$query = ['q' => self::configurationSearchQuery(search: $search), 'page' => $page->page, 'per_page' => min($page->perPage, 100)];
			$data = $this->codeSearchPage(query: $query);
			$allResults = array_map(fn (array $item): array => $this->configurationSearchResult(item: $item), $data['items'] ?? []);
			$this->logSearchComplete(data: $data, returned: count($allResults));

			return ['total_count' => $data['total_count'] ?? 0, 'results' => $allResults, 'page' => $page->page, 'per_page' => $page->perPage];
		} catch (GuzzleException $e) {
			throw $this->searchFailure(exception: $e, search: $search);
		}//end try
	}//end searchConfigurations()

	/**
	 * Log the end of a configuration search.
	 *
	 * @param array<string, mixed> $data     The Code Search response.
	 * @param int                  $returned The number of results in this page.
	 *
	 * @return void
	 */
	private function logSearchComplete(array $data, int $returned): void {
		$this->logger->info(
			message: self::LOG_TAG.'Search complete',
			context: self::logContext(
				extra: ['total_found' => $data['total_count'] ?? 0, 'returned_in_page' => $returned, 'api_calls_used' => 1]
			)
		);
	}//end logSearchComplete()

	/**
	 * The Code Search query for configuration files, narrowed by the user's terms.
	 *
	 * GitHub Code Search matches exact text, so the query looks for the
	 * `x-openregister` property name; terms such as `repo:owner/repo` are appended.
	 *
	 * @param string $search The user's search terms, possibly empty.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private static function configurationSearchQuery(string $search): string {
		$searchQuery = '"x-openregister" extension:json';
		if (empty($search) === false) {
			$searchQuery .= ' '.$search;
		}

		return $searchQuery;
	}//end configurationSearchQuery()

	/**
	 * Fetch one page of GitHub Code Search results, sorted by repository stars.
	 *
	 * @param array{q: string, page: int, per_page: int} $query The query, page and page size.
	 *
	 * @return array<string, mixed> The decoded response.
	 *
	 * @throws GuzzleException If the request fails.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function codeSearchPage(array $query): array {
		$this->logger->debug(
			message: self::LOG_TAG.'GitHub Code Search query',
			context: self::logContext(extra: ['query' => $query['q'], 'page' => $query['page'], 'per_page' => $query['per_page']])
		);

		$data = $this->getJson(url: GitHubTokens::API_BASE.'/search/code', options: ['query' => $query + ['sort' => 'stars', 'order' => 'desc']]);
		$context = self::logContext(extra: self::searchResponseSummary(data: $data));
		$this->logger->debug(message: self::LOG_TAG.'GitHub Code Search response', context: $context);

		return $data;
	}//end codeSearchPage()

	/**
	 * The log keys that summarize a Code Search response.
	 *
	 * @param array<string, mixed> $data The decoded response.
	 *
	 * @return array{total_count: mixed, items_count: int, incomplete_results: mixed}
	 */
	private static function searchResponseSummary(array $data): array {
		return [
			'total_count' => $data['total_count'] ?? 0,
			'items_count' => count($data['items'] ?? []),
			'incomplete_results' => $data['incomplete_results'] ?? false,
		];
	}//end searchResponseSummary()

	/**
	 * One search hit as a configuration result, with details read from the file.
	 *
	 * The details come from the cache or from raw.githubusercontent.com, which
	 * does not count against the API rate limit.
	 *
	 * @param array<string, mixed> $item The Code Search item.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function configurationSearchResult(array $item): array {
		$repository = $item['repository'];
		$location = new GitHubFileLocation(
			owner: $repository['owner']['login'],
			repo: $repository['name'],
			path: $item['path'],
			branch: $repository['default_branch'] ?? 'main'
		);
		$fileSha = $item['sha'] ?? null;
		$configDetails = $this->details->getEnrichedConfigDetails(location: $location, fileSha: $fileSha);

		return self::searchResultFields(item: $item, location: $location) + ['config' => $configDetails];
	}//end configurationSearchResult()

	/**
	 * The fields of a search result that come from the Code Search item itself.
	 *
	 * @param array<string, mixed> $item     The Code Search item; its `sha` is the file's blob SHA, if given.
	 * @param GitHubFileLocation   $location The file the item points at.
	 *
	 * @return array<string, mixed>
	 */
	private static function searchResultFields(array $item, GitHubFileLocation $location): array {
		$repository = $item['repository'];
		$rawUrl = "https://raw.githubusercontent.com/{$location->owner}/{$location->repo}/{$location->branch}/{$location->path}";
		return [
			'repository' => $repository['full_name'], 'owner' => $location->owner, 'repo' => $location->repo, 'path' => $location->path,
			'url' => $item['html_url'],
			'stars' => $repository['stargazers_count'] ?? 0,
			'description' => $repository['description'] ?? '',
			'name' => basename($location->path, '.json'),
			'branch' => $location->branch,
			'raw_url' => $rawUrl,
			'sha' => $item['sha'] ?? null,
			'organization' => self::searchResultOrganization(owner: $repository['owner']),
		];
	}//end searchResultFields()

	/**
	 * The organization block of a search result.
	 *
	 * @param array<string, mixed> $owner The repository owner from the Code Search item.
	 *
	 * @return array{name: mixed, avatar_url: mixed, type: mixed, url: mixed}
	 */
	private static function searchResultOrganization(array $owner): array {
		return [
			'name' => $owner['login'],
			'avatar_url' => $owner['avatar_url'] ?? '',
			'type' => $owner['type'] ?? 'User',
			'url' => $owner['html_url'] ?? '',
		];
	}//end searchResultOrganization()

	/**
	 * Log a failed search and turn it into an exception with a user-facing message.
	 *
	 * @param GuzzleException $exception The request failure.
	 * @param string          $search    The user's search terms.
	 *
	 * @return Exception
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function searchFailure(GuzzleException $exception, string $search): Exception {
		$errorMessage = $exception->getMessage();
		$statusCode = self::statusOf(exception: $exception);

		$this->logger->error(
			message: self::LOG_TAG.'GitHub API search failed',
			context: self::logContext(extra: ['error' => $errorMessage, 'status_code' => $statusCode, '_search' => $search])
		);

		return new Exception($this->getGitHubErrorMessage(statusCode: $statusCode, rawError: $errorMessage));
	}//end searchFailure()

	/**
	 * Get user-friendly error message based on GitHub API error
	 *
	 * The full raw error is never returned; it only decides between messages.
	 *
	 * @param int|null $statusCode HTTP status code
	 * @param string $rawError Raw error message
	 *
	 * @return string User-friendly error message
	 *
	 * @since 0.2.10
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function getGitHubErrorMessage(?int $statusCode, string $rawError): string {
		$isRateLimit = stripos($rawError, 'rate limit') !== false;
		if ($statusCode === 403) {
			return $this->forbiddenMessage(isRateLimit: $isRateLimit);
		}

		$known = self::STATUS_MESSAGES[$statusCode ?? 0] ?? null;
		if ($known !== null) {
			return $known;
		}

		if ($isRateLimit === true) {
			return 'GitHub API rate limit exceeded. Please wait a few minutes or configure an API token in Settings.';
		}

		return 'GitHub API request failed. Please try again or check your API token configuration in Settings.';
	}//end getGitHubErrorMessage()

	/**
	 * The user-facing message for a 403: a rate limit, with or without a token, or a refusal.
	 *
	 * @param bool $isRateLimit Whether the raw error names a rate limit.
	 *
	 * @return string
	 */
	private function forbiddenMessage(bool $isRateLimit): string {
		if ($isRateLimit === false) {
			return 'Access forbidden. Please check your GitHub API token permissions in Settings.';
		}

		$token = $this->tokens->appToken();
		if (empty($token) === true) {
			return 'GitHub API rate limit exceeded (60 requests/hour for unauthenticated). Please configure a GitHub API '
				.'token in Settings to increase to 5,000 requests/hour (30/minute for Code Search).';
		}

		return 'GitHub Code Search API rate limit exceeded (30 requests per minute). Please wait a few minutes before '
			.'trying again. The discovery search makes multiple API calls to find configurations.';
	}//end forbiddenMessage()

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
	public function enrichConfigurationDetails(GitHubFileLocation $location): ?array {
		return $this->details->enrichConfigurationDetails(location: $location);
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
	public function getBranches(string $owner, string $repo): array {
		$where = ['owner' => $owner, 'repo' => $repo];
		try {
			$this->logger->info(message: self::LOG_TAG.'Fetching branches from GitHub', context: self::logContext(extra: $where));
			$branches = $this->getJson(url: GitHubTokens::API_BASE."/repos/{$owner}/{$repo}/branches");

			return array_map(self::branchSummary(...), $branches);
		} catch (GuzzleException $e) {
			throw $this->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'get branches', context: $where));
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
	public function getFileContent(GitHubFileLocation $location): array {
		$where = ['owner' => $location->owner, 'repo' => $location->repo, 'path' => $location->path, 'branch' => $location->branch];
		try {
			$this->logger->info(message: self::LOG_TAG.'Fetching file from GitHub', context: self::logContext(extra: $where));
			$url = GitHubTokens::API_BASE."/repos/{$location->owner}/{$location->repo}/contents/{$location->path}";
			$data = $this->getJson(url: $url, options: ['query' => ['ref' => $location->branch]]);

			return self::decodedContent(data: $data);
		} catch (GuzzleException $e) {
			throw $this->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'get file content', context: $where));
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
	public function listConfigurationFiles(GitHubFileLocation $directory): array {
		$where = ['owner' => $directory->owner, 'repo' => $directory->repo, 'branch' => $directory->branch];
		try {
			$this->logger->info(
				message: self::LOG_TAG.'Listing configuration files from GitHub',
				context: self::logContext(extra: $where + ['path' => $directory->path])
			);
			$searchQuery = "repo:{$directory->repoPath()} filename:openregister.json OR filename:*.openregister.json extension:json";
			$data = $this->getJson(url: GitHubTokens::API_BASE.'/search/code', options: ['query' => ['q' => $searchQuery]]);

			return $this->configurationFileEntries(items: $data['items'] ?? [], directory: $directory);
		} catch (GuzzleException $e) {
			throw $this->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'list files', context: $where));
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
		return [
			'path' => $item['path'], 'sha' => $item['sha'] ?? null, 'url' => $item['html_url'] ?? null,
			'config' => self::configurationSummary(configData: $configData, path: $item['path']),
		];
	}//end configurationFileEntry()

	/**
	 * The title, description, version, app and type a configuration file declares, with their defaults.
	 *
	 * @param array<string, mixed> $configData The decoded configuration file.
	 * @param string               $path       The file's path, which names it when it has no title.
	 *
	 * @return array<string, mixed> The summary.
	 */
	private static function configurationSummary(array $configData, string $path): array {
		$info = $configData['info'] ?? [];
		$xReg = $configData['x-openregister'] ?? [];

		return [
			'title' => $info['title'] ?? $xReg['title'] ?? basename($path),
			'description' => $info['description'] ?? $xReg['description'] ?? '',
			'version' => $info['version'] ?? $xReg['version'] ?? '1.0.0',
			'app' => $xReg['app'] ?? null,
			'type' => $xReg['type'] ?? 'manual',
		];
	}//end configurationSummary()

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
			return $this->skipFile(message: 'Failed to parse configuration file', extra: ['path' => $path, 'error' => $e->getMessage()]);
		}

		// Validate that it's a valid OpenRegister configuration.
		if (isset($content['openapi']) === false || isset($content['x-openregister']) === false) {
			return $this->skipFile(message: 'File does not contain required OpenRegister structure', extra: ['path' => $path]);
		}

		return $content;
	}//end parseConfigurationFile()

	/**
	 * Log why a configuration file was left out and answer that it was.
	 *
	 * @param string               $message The reason.
	 * @param array<string, mixed> $extra   The file path, and the error when there was one.
	 *
	 * @return array|null Null: the answer for a file that is not used.
	 */
	private function skipFile(string $message, array $extra): ?array {
		$this->logger->debug(message: self::LOG_TAG.$message, context: self::logContext(extra: $extra));

		return null;
	}//end skipFile()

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
	public function getRepositories(int $page = 1, int $perPage = 100): array {
		$token = $this->tokens->appToken();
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
		$repos = $this->getJson(url: GitHubTokens::API_BASE.'/user/repos', options: ['query' => $query]);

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
		$statusCode = self::statusOf(exception: $exception);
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
	public function getRepositoryInfo(string $owner, string $repo): array {
		try {
			$repoData = $this->getJson(url: GitHubTokens::API_BASE."/repos/{$owner}/{$repo}");
		} catch (GuzzleException $e) {
			$where = ['owner' => $owner, 'repo' => $repo];
			throw $this->requestFailure(exception: $e, call: new RepositoryApiCall(action: 'get repository info', context: $where));
		}

		return [
			'id' => $repoData['id'] ?? null, 'name' => $repoData['name'] ?? $repo, 'full_name' => $repoData['full_name'] ?? "{$owner}/{$repo}",
			'owner' => $repoData['owner']['login'] ?? $owner, 'private' => $repoData['private'] ?? false,
			'description' => $repoData['description'] ?? '',
			'default_branch' => $repoData['default_branch'] ?? 'main',
			'url' => $repoData['html_url'] ?? '',
		];
	}//end getRepositoryInfo()
}//end class
