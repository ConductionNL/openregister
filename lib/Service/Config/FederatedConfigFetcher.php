<?php

/**
 * Reads shared configuration back from GitHub.
 *
 * A single published bundle is read through the contents API and decoded; a
 * whole repository (or the paths asked for) is read as a package within the
 * engine's size and file-count bounds. Brokered reads never handle a token.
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

use RuntimeException;
use Throwable;

/**
 * Fetches published bundles and repository packages for the federated config engine.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigFetcher {
	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport  The broker and HTTP client a package read uses.
	 * @param GitHubDiscovery          $discovery  Reads single GitHub API paths.
	 * @param FederatedConfigRuntime   $runtime    The app config and logger a package read uses.
	 * @param GitHubRepoReader|null    $repoReader Reads a package; built on first use when null.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly GitHubDiscovery $discovery,
		private readonly FederatedConfigRuntime $runtime,
		private readonly ?GitHubRepoReader $repoReader = null,
	) {
	}//end __construct()

	/**
	 * The discovery cards of the configs published under a topic; none for a blank topic.
	 *
	 * @param string         $topic        The discovery topic.
	 * @param string|null    $credentialId Optional broker credential for an authenticated search.
	 * @param BrokerIdentity $identity     The app and acting user a brokered search names.
	 *
	 * @return array The cards.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function cards(string $topic, ?string $credentialId, BrokerIdentity $identity): array {
		$topic = trim($topic);
		if ($topic === '') {
			return [];
		}

		return $this->discovery->cards(topic: $topic, access: new GitHubReadAccess(credentialId: $credentialId, identity: $identity));
	}//end cards()

	/**
	 * The outcome of a topic search, narrowed by a term; the empty answer for a blank topic.
	 *
	 * @param string         $topic        The discovery topic.
	 * @param string         $term         A search term, or empty.
	 * @param string|null    $credentialId Optional broker credential for an authenticated search.
	 * @param BrokerIdentity $identity     The app and acting user a brokered search names.
	 *
	 * @return array The search answer, with its outcome.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function searchOutcome(string $topic, string $term, ?string $credentialId, BrokerIdentity $identity): array {
		$topic = trim($topic);
		if ($topic === '') {
			return $this->discovery->emptyAnswer();
		}

		$read = $this->discovery->read(
			path: $this->discovery->searchPath(topic: $topic, term: trim($term)),
			access: new GitHubReadAccess(credentialId: $credentialId, identity: $identity)
		);

		return $this->discovery->searchAnswer(topic: $topic, read: $read);
	}//end searchOutcome()

	/**
	 * Fetch a published bundle file from a GitHub repository.
	 *
	 * The bridge between discover() (which returns repo cards) and install()
	 * (which takes a bundle): given a repo and the path of its bundle file, this
	 * reads and decodes it. Public repos are read anonymously; a broker credential
	 * is used when supplied (rate limit, private repos).
	 *
	 * @param string $repo The `owner/repo`.
	 * @param string $path The bundle file path within the repo.
	 * @param string|null $credentialId Optional broker credential for an authenticated read.
	 * @param BrokerIdentity $identity The app and acting user the broker calls are made for.
	 *
	 * @return array The decoded bundle.
	 *
	 * @throws RuntimeException When the file cannot be fetched or decoded.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function bundle(string $repo, string $path, ?string $credentialId, BrokerIdentity $identity): array {
		return $this->fetchPublishedBundle(
			request: new BundleFetchRequest(
				repo: trim($repo),
				path: ltrim(trim($path), '/'),
				credentialId: $credentialId,
				brokerIdentity: $identity
			)
		);
	}//end bundle()

	/**
	 * Read a package's files out of a GitHub repository at a ref (G3).
	 *
	 * Unlike {@see fetchBundle()}, which reads one JSON file, this reads every
	 * file the caller names — a markdown package and the auxiliary files beside
	 * it, or a bundle's `skills/` and `agents/` trees — with ONE tarball download
	 * where it can, and falls back to the tree and one contents read per file
	 * when it cannot. A brokered read that the broker refuses is retried
	 * anonymously. The files are returned as they are; decoding a format is the
	 * calling type's job.
	 *
	 * @param string              $repo         The `owner/repo`.
	 * @param string|null         $ref          A branch, tag or commit; the default branch when null.
	 * @param array<int, string>  $paths        Exact paths, and prefixes ending in `/`; [] reads every file.
	 * @param string|null         $credentialId Optional broker credential for an authenticated read.
	 * @param BrokerIdentity|null $identity     The app and acting user a brokered read names; OpenRegister when null.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string} `source` is `archive`,
	 *                                                                              `tree`, or `none` when
	 *                                                                              the repository could not be read.
	 *
	 * @throws RuntimeException When the repository or the ref is not a safe GitHub coordinate.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function package(
		string $repo,
		?string $ref = null,
		array $paths = [],
		?string $credentialId = null,
		?BrokerIdentity $identity = null
	): array {
		return $this->repoReader()->files(
			read: GitHubRepoRead::of(repo: $repo, ref: $ref, credentialId: $credentialId, identity: $identity),
			paths: $paths,
			maxBytes: FederatedConfigService::MAX_PACKAGE_BYTES,
			maxFiles: FederatedConfigService::MAX_PACKAGE_FILES
		);
	}//end package()

	/**
	 * The package reader: the injected one, else one over this service's transport.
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
}//end class
