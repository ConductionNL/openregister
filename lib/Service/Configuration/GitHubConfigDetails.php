<?php

/**
 * OpenRegister GitHub configuration details
 *
 * Reads a configuration file's title, version and type from GitHub, cached by the file's SHA.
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
use OCP\Http\Client\IClient;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;

/**
 * A configuration file's details (title, description, version, app, type), read from
 * raw.githubusercontent.com and cached for a week under the file's SHA.
 *
 * Split from GitHubRepositoryReader, which uses it for search results and enrichment.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubConfigDetails
{
	/**
	 * The tag every GitHub log message starts with.
	 */
	private const LOG_TAG = '[GitHubHandler] ';

	/**
	 * Cache instance for storing enriched configuration data
	 *
	 * @var ICache
	 */
	private ICache $cache;

	/**
	 * Constructor.
	 *
	 * @param IClient         $client       HTTP client.
	 * @param ICacheFactory   $cacheFactory Cache factory.
	 * @param LoggerInterface $logger       Logger.
	 */
	public function __construct(
		private readonly IClient $client,
		ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed('openregister_github_configs');
	}//end __construct()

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
	public function getEnrichedConfigDetails(GitHubFileLocation $location, ?string $fileSha): array {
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
		$this->logger->debug(message: self::LOG_TAG.'Enriching configuration details from raw URL', context: self::logContext(extra: ['url' => $rawUrl]));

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
