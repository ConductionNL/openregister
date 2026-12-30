<?php

/**
 * OpenRegister PublishedBundleFetch
 *
 * Reads one published bundle file out of a GitHub repository through the
 * contents API and decodes it: the bridge between a discovered repository and
 * an install.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;
use Throwable;

/**
 * Fetches and decodes the bundle file a fetch request names.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class PublishedBundleFetch {

	/**
	 * Bundle the collaborator.
	 *
	 * @param GitHubDiscovery $discovery Reads single GitHub API paths, brokered or anonymously.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function __construct(
		private readonly GitHubDiscovery $discovery,
	) {
	}//end __construct()

	/**
	 * Read and decode the bundle file a fetch request names.
	 *
	 * @param BundleFetchRequest $request The repo, the file path and the optional credential.
	 *
	 * @return array<string, mixed> The decoded bundle.
	 *
	 * @throws RuntimeException When the file cannot be fetched or decoded.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function fetch(BundleFetchRequest $request): array {
		if ($request->repo === '' || $request->path === '') {
			throw new RuntimeException('Fetching a bundle needs a repo and a path.');
		}

		$access = new GitHubReadAccess(credentialId: $request->credentialId, identity: $request->identity());
		try {
			$body = $this->discovery->get(path: $request->contentsPath(), access: $access);
		} catch (Throwable $e) {
			throw new RuntimeException(sprintf('Could not fetch %s from %s: %s', $request->path, $request->repo, $e->getMessage()));
		}

		return self::decode(body: $body, where: $request->where());
	}//end fetch()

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
	private static function decode(string $body, string $where): array {
		$meta = json_decode($body, true);
		if (is_array($meta) === false || isset($meta['content']) === false) {
			throw new RuntimeException(sprintf('No bundle at %s.', $where));
		}

		$decoded = base64_decode((string) $meta['content'], true);
		if ($decoded === false) {
			throw new RuntimeException(sprintf('Bundle at %s is not valid base64.', $where));
		}

		$bundle = json_decode($decoded, true);
		if (is_array($bundle) === false) {
			throw new RuntimeException(sprintf('Bundle at %s is not valid JSON.', $where));
		}

		return $bundle;
	}//end decode()
}//end class
