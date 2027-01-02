<?php

/**
 * OpenRegister GitHub configuration search result
 *
 * Turns one GitHub Code Search hit into a configuration search result.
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
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCP\Http\Client\IClient;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * One Code Search hit as a configuration result: the repository, file and
 * organization fields from the hit, plus the configuration's details read
 * through the cache, which {@see enrich()} also answers on its own.
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */
class GitHubSearchResult {

	/**
	 * Reads a configuration's details, through the cache.
	 *
	 * @var GitHubConfigDetails
	 */
	private readonly GitHubConfigDetails $details;

	/**
	 * Constructor.
	 *
	 * @param IClient         $client       HTTP client.
	 * @param ICacheFactory   $cacheFactory Cache factory, for the enriched configuration details.
	 * @param LoggerInterface $logger       Logger.
	 */
	public function __construct(IClient $client, ICacheFactory $cacheFactory, LoggerInterface $logger) {
		$this->details = new GitHubConfigDetails(client: $client, cacheFactory: $cacheFactory, logger: $logger);
	}//end __construct()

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
	public function fromItem(array $item): array {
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
	}//end fromItem()

	/**
	 * A configuration's details, read through the cache.
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch of the configuration file.
	 *
	 * @return array<string, mixed>|null The details, or null when they cannot be read.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function enrich(GitHubFileLocation $location): ?array {
		return $this->details->enrichConfigurationDetails(location: $location);
	}//end enrich()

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
}//end class
