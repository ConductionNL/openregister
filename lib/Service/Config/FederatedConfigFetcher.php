<?php

/**
 * Reads published bundles and packages out of GitHub.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;
use Throwable;

/**
 * Fetches a published bundle file or a repository package.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class FederatedConfigFetcher {

	/**
	 * The most bytes one package read returns (16 MiB).
	 *
	 * @var int
	 */
	public const MAX_PACKAGE_BYTES = 16777216;

	/**
	 * The most files a file-by-file package read fetches.
	 *
	 * @var int
	 */
	public const MAX_PACKAGE_FILES = 4096;

	/**
	 * Searches GitHub for published bundles and reads single API paths.
	 *
	 * @var GitHubDiscovery
	 */
	private readonly GitHubDiscovery $discovery;

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport  The credential, signing and HTTP collaborators.
	 * @param FederatedConfigRuntime   $runtime    The org settings store and the logger.
	 * @param GitHubRepoReader|null    $repoReader Reads packages out of repositories; built from the transport when null.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly FederatedConfigRuntime $runtime,
		private readonly ?GitHubRepoReader $repoReader = null,
	) {
		$this->discovery = new GitHubDiscovery(transport: $transport, runtime: $runtime);
	}//end __construct()

	/**
	 * Find published bundles carrying a topic, as cards.
	 *
	 * @param string         $topic        The discovery topic.
	 * @param string|null    $credentialId The broker credential for an authenticated search, if any.
	 * @param BrokerIdentity $identity     The app and user the broker acts for.
	 *
	 * @return array The cards.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function discover(string $topic, ?string $credentialId, BrokerIdentity $identity): array {
		$topic = trim($topic);
		if ($topic === '') {
			return [];
		}

		return $this->discovery->cards(topic: $topic, access: new GitHubReadAccess(credentialId: $credentialId, identity: $identity));
	}//end discover()

	/**
	 * Search for published bundles and say how GitHub answered.
	 *
	 * @param string         $topic        The discovery topic.
	 * @param string         $term         An optional search term.
	 * @param string|null    $credentialId The broker credential for an authenticated search, if any.
	 * @param BrokerIdentity $identity     The app and user the broker acts for.
	 *
	 * @return array The outcome and its cards.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function discoverOutcome(string $topic, string $term, ?string $credentialId, BrokerIdentity $identity): array {
		$topic = trim($topic);
		if ($topic === '') {
			return $this->discovery->emptyAnswer();
		}

		$read = $this->discovery->read(
			path: $this->discovery->searchPath(topic: $topic, term: trim($term)),
			access: new GitHubReadAccess(credentialId: $credentialId, identity: $identity)
		);

		return $this->discovery->searchAnswer(topic: $topic, read: $read);
	}//end discoverOutcome()

	/**
	 * Fetch one published bundle file.
	 *
	 * @param string         $repo         The `owner/name` repository.
	 * @param string         $path         The bundle file path.
	 * @param string|null    $credentialId The broker credential for an authenticated read, if any.
	 * @param BrokerIdentity $identity     The app and user the broker acts for.
	 *
	 * @return array The decoded bundle.
	 *
	 * @throws RuntimeException When the bundle cannot be read or decoded.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function fetchBundle(string $repo, string $path, ?string $credentialId, BrokerIdentity $identity): array {
		return $this->fetchPublishedBundle(
			request: new BundleFetchRequest(
				repo: trim($repo),
				path: ltrim(trim($path), '/'),
				credentialId: $credentialId,
				brokerIdentity: $identity
			)
		);
	}//end fetchBundle()

	/**
	 * Read a repository's package files within the byte and file caps.
	 *
	 * @param string               $repo         The `owner/name` repository.
	 * @param string|null          $ref          The branch, tag or commit; the default branch when null.
	 * @param array<int, string>   $paths        The paths to read; the whole package when empty.
	 * @param string|null          $credentialId The broker credential to read as, if any.
	 * @param BrokerIdentity|null  $identity     The app and user the broker acts for.
	 *
	 * @return array The package files.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function package(string $repo, ?string $ref, array $paths, ?string $credentialId, ?BrokerIdentity $identity): array {
		return $this->repoReader()->files(
			read: GitHubRepoRead::of(repo: $repo, ref: $ref, credentialId: $credentialId, identity: $identity),
			paths: $paths,
			maxBytes: self::MAX_PACKAGE_BYTES,
			maxFiles: self::MAX_PACKAGE_FILES
		);
	}//end package()

	/**
	 * Read and decode the bundle file a fetch request names.
	 *
	 * @param BundleFetchRequest $request The repo, the file path and the optional credential.
	 *
	 * @return array The decoded bundle.
	 *
	 * @throws RuntimeException When the file cannot be fetched or decoded.
	 */
	private function fetchPublishedBundle(BundleFetchRequest $request): array {
		if ($request->repo === '' || $request->path === '') {
			throw new RuntimeException('Fetching a bundle needs a repo and a path.');
		}

		$access = new GitHubReadAccess(credentialId: $request->credentialId, identity: $request->identity());
		try {
			$body = $this->discovery->get(path: $request->contentsPath(), access: $access);
		} catch (Throwable $e) {
			throw new RuntimeException(sprintf('Could not fetch %s from %s: %s', $request->path, $request->repo, $e->getMessage()));
		}

		return $this->decodeBundle(body: $body, where: $request->where());
	}//end fetchPublishedBundle()

	/**
	 * Decode a contents-API response body into the bundle it carries.
	 *
	 * @param string $body  The response body.
	 * @param string $where The file path and repo, as `<path> in <repo>` (for messages).
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When there is no content, or it is not base64 JSON.
	 */
	private function decodeBundle(string $body, string $where): array {
		$meta = json_decode($body, true);
		if (is_array($meta) === false || isset($meta['content']) === false) {
			throw new RuntimeException(sprintf('No bundle at %s.', $where));
		}

		$decoded = base64_decode((string)$meta['content'], true);
		if ($decoded === false) {
			throw new RuntimeException(sprintf('Bundle at %s is not valid base64.', $where));
		}

		$bundle = json_decode($decoded, true);
		if (is_array($bundle) === false) {
			throw new RuntimeException(sprintf('Bundle at %s is not valid JSON.', $where));
		}

		return $bundle;
	}//end decodeBundle()

	/**
	 * The package reader: the injected one, else one over the transport.
	 *
	 * @return GitHubRepoReader
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	private function repoReader(): GitHubRepoReader {
		return ($this->repoReader ?? new GitHubRepoReader(
			transport: $this->transport,
			extractor: new GitHubArchiveExtractor(),
			logger: $this->runtime->logger,
			appConfig: $this->runtime->appConfig
		));
	}//end repoReader()
}//end class
