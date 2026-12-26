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
		$index = $this->indexOf(provider: $provider);
		if ($index === null) {
			return null;
		}

		try {
			$body = $this->fetcher->get(provider: $provider, url: $index['url'])->body;
		} catch (SchemaFetchException) {
			return null;
		}

		return $this->match(pattern: $index['pattern'], body: $body);
	}//end latest()

	/**
	 * The index URL and pattern a provider declares, or null when it lacks either.
	 *
	 * @param SchemaProvider $provider The provider.
	 *
	 * @return array{url: string, pattern: string}|null The index.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function indexOf(SchemaProvider $provider): ?array {
		$index = array_filter(
			['url' => ($provider->config['versionIndexUrl'] ?? null), 'pattern' => ($provider->config['versionPattern'] ?? null)],
			static fn (mixed $value): bool => is_string($value) === true && $value !== ''
		);
		if (count($index) !== 2) {
			return null;
		}

		return $index;
	}//end indexOf()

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
		$version = trim((string) $this->firstCapture(pattern: $pattern, body: $body));
		if (preg_match(self::VERSION_SHAPE, $version) !== 1) {
			return null;
		}

		return $version;
	}//end match()

	/**
	 * The first capture group of the pattern, without a warning for an invalid admin-supplied pattern.
	 *
	 * @param string $pattern The PCRE.
	 * @param string $body    The text.
	 *
	 * @return string|null The capture, null when nothing matched or the pattern is invalid.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function firstCapture(string $pattern, string $body): ?string {
		$matches = [];
		set_error_handler(static fn (): bool => true);
		try {
			$found = preg_match($pattern, $body, $matches);
		} finally {
			restore_error_handler();
		}

		if ($found !== 1) {
			return null;
		}

		return ($matches[1] ?? null);
	}//end firstCapture()

}//end class
