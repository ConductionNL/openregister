<?php

/**
 * OpenRegister configuration source fetcher
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use Exception;
use GuzzleHttp\Client;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubFilesInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Service\Configuration\GitLabHandlerInterface;

/**
 * Fetches the content of a configuration from its remote source.
 *
 * Reads a configuration's GitHub, GitLab or URL source and returns the decoded
 * document; importing it stays with the sync job.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ConfigurationSourceFetcher {
	/**
	 * Bundle the remote clients.
	 *
	 * @param GitHubFilesInterface   $githubService GitHub service
	 * @param GitLabHandlerInterface $gitlabService GitLab service
	 * @param Client                 $httpClient    HTTP client
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		private readonly GitHubFilesInterface $githubService,
		private readonly GitLabHandlerInterface $gitlabService,
		private readonly Client $httpClient,
	) {
	}//end __construct()

	/**
	 * Fetch the decoded configuration document from the configuration's source.
	 *
	 * @param Configuration $configuration The configuration to fetch
	 *
	 * @return array The decoded configuration document
	 *
	 * @throws Exception When the source type is unsupported or the fetch fails
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function fetch(Configuration $configuration): array {
		$sourceType = $configuration->getSourceType();
		return match ($sourceType) {
			'github' => $this->fromGitHub(configuration: $configuration),
			'gitlab' => $this->fromGitLab(configuration: $configuration),
			'url' => $this->fromUrl(configuration: $configuration),
			default => throw new Exception("Unsupported source type: {$sourceType}"),
		};
	}//end fetch()

	/**
	 * Fetch the file a GitHub configuration points at.
	 *
	 * @param Configuration $configuration The configuration to fetch
	 *
	 * @return array The decoded configuration document
	 *
	 * @throws Exception When the repository or path is missing
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function fromGitHub(Configuration $configuration): array {
		$githubRepo = $configuration->getGithubRepo();
		$githubPath = $configuration->getGithubPath();
		if (empty($githubRepo) === true || empty($githubPath) === true) {
			throw new Exception('GitHub repository and path are required');
		}

		// The repository is stored as owner/repo.
		[$owner, $repo] = explode('/', $githubRepo);
		return $this->githubService->getFileContent(
			location: new GitHubFileLocation(owner: $owner, repo: $repo, path: $githubPath, branch: $configuration->getGithubBranch() ?? 'main')
		);
	}//end fromGitHub()

	/**
	 * Fetch the file a GitLab configuration points at.
	 *
	 * @param Configuration $configuration The configuration to fetch
	 *
	 * @return array The decoded configuration document
	 *
	 * @throws Exception When the source URL is missing or malformed
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function fromGitLab(Configuration $configuration): array {
		$sourceUrl = $configuration->getSourceUrl();

		if (empty($sourceUrl) === true) {
			throw new Exception('Source URL is required for GitLab sync');
		}

		[, $namespace, $project, $ref, $path] = $this->gitlabFileLocation(sourceUrl: $sourceUrl);
		$projectData = $this->gitlabService->getProjectByPath(namespace: $namespace, project: $project);
		return $this->gitlabService->getFileContent(projectId: $projectData['id'], path: $path, ref: $ref);
	}//end fromGitLab()

	/**
	 * Fetch the JSON document a URL configuration points at.
	 *
	 * @param Configuration $configuration The configuration to fetch
	 *
	 * @return array The decoded configuration document
	 *
	 * @throws Exception When the source URL is missing or the response is not JSON
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function fromUrl(Configuration $configuration): array {
		$sourceUrl = $configuration->getSourceUrl();

		if (empty($sourceUrl) === true) {
			throw new Exception('Source URL is required');
		}

		// Fetch content from URL.
		$response = $this->httpClient->request('GET', $sourceUrl);
		$content  = $response->getBody()->getContents();

		$configData = json_decode($content, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			throw new Exception('Invalid JSON in URL response: ' . json_last_error_msg());
		}

		return $configData;
	}//end fromUrl()

	/**
	 * Split a GitLab blob URL into namespace, project, ref and path.
	 *
	 * @param string $sourceUrl The GitLab blob URL
	 *
	 * @return array The preg_match groups, whole match first
	 *
	 * @throws Exception When the URL is not a GitLab blob URL
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function gitlabFileLocation(string $sourceUrl): array {
		if (preg_match('#gitlab\.com/([^/]+)/([^/]+)/-/blob/([^/]+)/(.+)$#', $sourceUrl, $matches) !== 1) {
			throw new Exception('Invalid GitLab URL format');
		}

		return $matches;
	}//end gitlabFileLocation()
}//end class
