<?php

/**
 * OpenRegister GitHubConfigurationSearch
 *
 * Finds OpenRegister configurations on GitHub and enriches each hit with its file's metadata (cached).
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
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\RepositorySearchPage;
use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use OCP\ICache;
use Psr\Log\LoggerInterface;

/**
 * Finds OpenRegister configurations on GitHub and enriches each hit with its file's metadata (cached).
 *
 * Split out of GitHubHandler, which delegates to it; behaviour is unchanged.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */
final class GitHubConfigurationSearch {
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
	 * HTTP client, taken from the shared transport.
	 *
	 * @var IClient
	 */
	private readonly IClient $client;

	/**
	 * App-level configuration (the server token), taken from the shared transport.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Logger, taken from the shared transport.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param GitHubRequests $requests The shared API transport (also gives the client, app config and logger).
	 * @param ICache $cache Cache of enriched configuration details.
	 */
	public function __construct(
		private readonly GitHubRequests $requests,
		private readonly ICache $cache,
	) {
		$this->client = $requests->client;
		$this->appConfig = $requests->appConfig;
		$this->logger = $requests->logger;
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

		$options = ['query' => $query + ['sort' => 'stars', 'order' => 'desc']];
		$data = $this->requests->getJson(url: GitHubRequests::API_BASE.'/search/code', options: $options);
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
		$configDetails = $this->getEnrichedConfigDetails(location: $location, fileSha: $fileSha);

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
		$statusCode = $this->requests->statusOf(exception: $exception);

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

		$token = $this->appConfig->getValueString('openregister', 'github_api_token', '');
		if (empty($token) === true) {
			return 'GitHub API rate limit exceeded (60 requests/hour for unauthenticated). Please configure a GitHub API '
				.'token in Settings to increase to 5,000 requests/hour (30/minute for Code Search).';
		}

		return 'GitHub Code Search API rate limit exceeded (30 requests per minute). Please wait a few minutes before '
			.'trying again. The discovery search makes multiple API calls to find configurations.';
	}//end forbiddenMessage()

	/**
	 * Get enriched configuration details from cache or fetch if not cached
	 *
	 * Uses file SHA as cache key to automatically invalidate when file changes.
	 * Falls back to fetching without caching if SHA is not available.
	 *
	 * @param GitHubFileLocation $location The configuration file
	 * @param string|null        $fileSha  File SHA for cache invalidation
	 *
	 * @return array Configuration details
	 *
	 * @since 0.2.11
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function getEnrichedConfigDetails(GitHubFileLocation $location, ?string $fileSha): array {
		$cacheKey = self::configCacheKey(location: $location, fileSha: $fileSha);
		$cached = $this->cachedConfigDetails(cacheKey: $cacheKey);
		if ($cached !== null) {
			return $cached;
		}

		$enriched = $this->enrichConfigurationDetails(location: $location);
		if ($enriched === null) {
			return ['title' => basename($location->path, '.json'), 'description' => '', 'version' => 'v.unknown', 'app' => null, 'type' => 'unknown'];
		}

		$this->cacheConfigDetails(cacheKey: $cacheKey, details: $enriched);
		return $enriched;
	}//end getEnrichedConfigDetails()

	/**
	 * The cache key of a file's enriched details, or null when the file has no SHA.
	 *
	 * @param GitHubFileLocation $location The file.
	 * @param string|null        $fileSha  The file's blob SHA.
	 *
	 * @return string|null
	 */
	private static function configCacheKey(GitHubFileLocation $location, ?string $fileSha): ?string {
		if ($fileSha === null) {
			return null;
		}

		return "config_{$location->owner}_{$location->repo}_{$fileSha}";
	}//end configCacheKey()

	/**
	 * Configuration details cached under a key, or null.
	 *
	 * @param string|null $cacheKey The key, or null when the file has no SHA (never cached).
	 *
	 * @return mixed The cached details, or null when there are none.
	 */
	private function cachedConfigDetails(?string $cacheKey): mixed {
		if ($cacheKey === null) {
			return null;
		}

		$cached = $this->cache->get($cacheKey);
		if ($cached !== null) {
			$this->logger->debug(message: self::LOG_TAG.'Using cached config details', context: self::logContext(extra: ['cache_key' => $cacheKey]));
		}

		return $cached;
	}//end cachedConfigDetails()

	/**
	 * Cache enriched details for 7 days; the file cannot change while its SHA is the same.
	 *
	 * @param string|null          $cacheKey The key, or null when the file has no SHA (not cached).
	 * @param array<string, mixed> $details  The details.
	 *
	 * @return void
	 */
	private function cacheConfigDetails(?string $cacheKey, array $details): void {
		if ($cacheKey === null) {
			return;
		}

		$this->cache->set($cacheKey, $details, 7 * 24 * 60 * 60);
		$this->logger->debug(message: self::LOG_TAG.'Cached config details', context: self::logContext(extra: ['cache_key' => $cacheKey]));
	}//end cacheConfigDetails()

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
		try {
			$data = $this->getRawConfiguration(location: $location);
			if ($data === null) {
				return null;
			}

			return self::configurationMetadata(data: $data, path: $location->path);
		} catch (Exception $e) {
			$where = ['owner' => $location->owner, 'repo' => $location->repo, 'path' => $location->path, 'error' => $e->getMessage()];
			$this->logger->warning(message: self::LOG_TAG.'Failed to enrich configuration details', context: self::logContext(extra: $where));
			return null;
		}//end try
	}//end enrichConfigurationDetails()

	/**
	 * The metadata a configuration document describes itself with.
	 *
	 * @param array<string, mixed> $data The decoded document.
	 * @param string               $path The file path, for the default title.
	 *
	 * @return array<string, mixed>
	 */
	private static function configurationMetadata(array $data, string $path): array {
		return [
			'title' => $data['info']['title'] ?? basename($path, '.json'),
			'description' => $data['info']['description'] ?? '',
			'version' => $data['info']['version'] ?? 'v.unknown',
			'app' => $data['x-openregister']['app'] ?? null,
			'type' => $data['x-openregister']['type'] ?? 'unknown',
			'openregister' => $data['x-openregister']['openregister'] ?? null,
		];
	}//end configurationMetadata()

	/**
	 * Fetch and decode a JSON file from raw.githubusercontent.com.
	 *
	 * The raw host does not count against the API rate limit.
	 *
	 * @param GitHubFileLocation $location The file.
	 *
	 * @return array|null The decoded document (empty for a JSON scalar), or null when it is not valid JSON.
	 *
	 * @throws Exception When a segment is unsafe or the request fails.
	 */
	private function getRawConfiguration(GitHubFileLocation $location): ?array {
		$rawUrl = $location->rawUrl();
		$this->logger->debug(
			message: self::LOG_TAG.'Enriching configuration details from raw URL',
			context: self::logContext(extra: ['url' => $rawUrl])
		);

		$response = $this->client->request('GET', $rawUrl, ['headers' => ['Accept' => 'application/json'], 'allow_redirects' => false]);

		$data = json_decode($response->getBody(), true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$context = self::logContext(extra: ['url' => $rawUrl, 'error' => json_last_error_msg()]);
			$this->logger->warning(message: self::LOG_TAG.'Failed to parse configuration JSON', context: $context);
			return null;
		}

		if (is_array($data) === false) {
			return [];
		}

		return $data;
	}//end getRawConfiguration()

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
}//end class
