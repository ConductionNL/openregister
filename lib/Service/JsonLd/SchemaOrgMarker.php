<?php

/**
 * SchemaOrgMarker: expands a schema-level `x-schema-org` marker into schema.org IRIs.
 *
 * A single value or a list; each entry is a `schema:` CURIE or an absolute IRI, anything else is dropped.
 * Split out of JsonLdContextService, which delegates to it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * The expansion of an `x-schema-org` marker.
 *
 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
 */
final class SchemaOrgMarker {

	/**
	 * Expand a schema-level `x-schema-org` marker into absolute schema.org IRIs.
	 *
	 * Accepts a single value or an array. Each entry may be a compact CURIE
	 * (`schema:Organization` → `https://schema.org/Organization`) or an already-
	 * absolute IRI (passed through). Non-string / unresolvable entries are
	 * dropped.
	 *
	 * @param mixed $marker The raw `x-schema-org` marker value (string, array, or null).
	 *
	 * @return array<int, string> Expanded absolute IRIs (may be empty).
	 *
	 * @spec openspec/changes/cross-app-semantic-references/specs/semantic-schema-references/spec.md
	 */
	public static function expand(mixed $marker): array {
		if ($marker === null) {
			return [];
		}

		$entries = [$marker];
		if (is_array($marker) === true) {
			$entries = $marker;
		}

		$iris = array_map(static fn (mixed $entry): ?string => self::expandEntry(entry: $entry), $entries);

		return array_values(array_filter($iris, static fn (?string $iri): bool => $iri !== null));
	}//end expand()

	/**
	 * Expand one entry: a `schema:` CURIE becomes a schema.org IRI, an absolute IRI passes through, anything else is dropped.
	 *
	 * @param mixed $entry The marker entry.
	 *
	 * @return string|null The absolute IRI, or null when the entry is dropped.
	 */
	private static function expandEntry(mixed $entry): ?string {
		if (is_string($entry) === false || $entry === '') {
			return null;
		}

		// Compact schema.org CURIE, e.g. `schema:Organization`.
		if (str_starts_with($entry, 'schema:') === true) {
			return self::schemaOrgIri(term: substr($entry, strlen('schema:')));
		}

		// Already an absolute IRI — accept as-is.
		if (AbsoluteIri::matches(value: $entry) === true) {
			return $entry;
		}

		return null;
	}//end expandEntry()

	/**
	 * The schema.org IRI of a CURIE's local part.
	 *
	 * @param string $term The part after `schema:`.
	 *
	 * @return string|null The IRI, or null for an empty term.
	 */
	private static function schemaOrgIri(string $term): ?string {
		if ($term === '') {
			return null;
		}

		return 'https://schema.org/'.$term;
	}//end schemaOrgIri()
}//end class
