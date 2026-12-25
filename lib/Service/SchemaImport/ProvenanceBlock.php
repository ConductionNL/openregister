<?php

/**
 * OpenRegister Schema Import — the configuration.importSource provenance block of a provider import (design.md section 4).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Builds the provenance a provider-imported schema carries: dialect, provider, reference,
 * upstream (url, iri, version, etag, commit, fetchedAt), the provider's licence, importedAt,
 * importedBy, include, the decided reference plan, baseline and a first lastCheck. Never a
 * credential: only the keys listed here are copied.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#requirement-imported-schemas-must-record-provenance-and-support-guarded-update-from-source
 */
class ProvenanceBlock {

	/**
	 * The upstream keys kept, in order.
	 *
	 * @var array<int, string>
	 */
	private const UPSTREAM_KEYS = ['url', 'iri', 'version', 'etag', 'commit', 'fetchedAt', 'sha256', 'fileName'];

	/**
	 * The provenance block for an import.
	 *
	 * @param SchemaProvider       $provider The provider imported from.
	 * @param array<string, mixed> $facts    reference, upstream, importedAt, importedBy, include, references, baseline.
	 *
	 * @return array<string, mixed> The importSource block.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#requirement-imported-schemas-must-record-provenance-and-support-guarded-update-from-source
	 */
	public function build(SchemaProvider $provider, array $facts): array {
		$upstream = $this->upstream(upstream: (array) ($facts['upstream'] ?? []));
		$block    = ['dialect' => $provider->dialect, 'provider' => $provider->id, 'reference' => (string) ($facts['reference'] ?? '')];
		$block   += ['upstream' => $upstream, 'license' => $provider->license, 'importedAt' => (string) ($facts['importedAt'] ?? '')];
		$block   += ['importedBy' => (string) ($facts['importedBy'] ?? '')];
		$block   += [
			'include' => array_values(array_map('strval', (array) ($facts['include'] ?? []))),
			'references' => (array) ($facts['references'] ?? []),
			'baseline' => (array) ($facts['baseline'] ?? []),
		];
		$block['lastCheck'] = ['at' => $block['importedAt'], 'upstreamVersion' => (string) ($upstream['version'] ?? ''), 'updateAvailable' => false];
		return $block;
	}//end build()

	/**
	 * The source column value for a provenance block: upstream.url, or null when there is none.
	 *
	 * @param array<string, mixed> $importSource The importSource block.
	 *
	 * @return string|null The URL.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#requirement-imported-schemas-must-record-provenance-and-support-guarded-update-from-source
	 */
	public function sourceUrl(array $importSource): ?string {
		$url = $importSource['upstream']['url'] ?? null;
		if (is_string($url) === false || $url === '') {
			return null;
		}

		return $url;
	}//end sourceUrl()

	/**
	 * The upstream block with only its known keys, empty values left out, iri only when it differs from url.
	 *
	 * @param array<string, mixed> $upstream The upstream facts.
	 *
	 * @return array<string, string> The upstream block.
	 */
	private function upstream(array $upstream): array {
		$kept = array_filter(
			array_intersect_key(array_map('strval', array_filter($upstream, 'is_scalar')), array_flip(self::UPSTREAM_KEYS)),
			static fn (string $value): bool => $value !== ''
		);
		if (($kept['iri'] ?? null) === ($kept['url'] ?? null)) {
			unset($kept['iri']);
		}

		return array_merge(array_intersect_key(array_flip(self::UPSTREAM_KEYS), $kept), $kept);
	}//end upstream()

}//end class
