<?php

/**
 * OpenRegister Schema Import — the latest release a provider's release index names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Reads the version of a document that does not name its own version from the provider's
 * release index: `config.versionIndexUrl` is fetched through the guarded fetcher and the first
 * match of `config.versionPattern` (a PCRE with one capture group) is the version. A provider
 * without both keys, an index that cannot be fetched and a pattern that does not match all give
 * null, so the caller falls back to the ETag.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
 */
class RdfReleaseIndex {

	/**
	 * A version as a URL segment may carry it.
	 */
	private const VERSION_SHAPE = '/^[0-9][0-9A-Za-z.\-]*$/';

	/**
	 * Constructor.
	 *
	 * @param SchemaDocumentFetcher $fetcher The guarded fetcher.
	 */
	public function __construct(
		private readonly SchemaDocumentFetcher $fetcher,
	) {
	}//end __construct()

	/**
	 * The latest version the index names, or null.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	public function latest(SchemaProvider $provider): ?string {
		$url     = ($provider->config['versionIndexUrl'] ?? null);
		$pattern = ($provider->config['versionPattern'] ?? null);
		if (is_string($url) === false || $url === '' || is_string($pattern) === false || $pattern === '') {
			return null;
		}

		try {
			$body = $this->fetcher->get(provider: $provider, url: $url)->body;
		} catch (SchemaFetchException) {
			return null;
		}

		return $this->match(pattern: $pattern, body: $body);
	}//end latest()

	/**
	 * The first capture of the pattern in the body, when it looks like a version.
	 *
	 * @param string $pattern The PCRE.
	 * @param string $body    The index text.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	public function match(string $pattern, string $body): ?string {
		$matches = [];
		// An invalid admin-supplied pattern must not raise a warning; preg_match then answers false.
		set_error_handler(static fn (): bool => true);
		try {
			$found = preg_match($pattern, $body, $matches);
		} finally {
			restore_error_handler();
		}

		if ($found !== 1 || isset($matches[1]) === false) {
			return null;
		}

		$version = trim($matches[1]);
		if (preg_match(self::VERSION_SHAPE, $version) !== 1) {
			return null;
		}

		return $version;
	}//end match()

}//end class
