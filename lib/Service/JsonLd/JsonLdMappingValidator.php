<?php

/**
 * JsonLdMappingValidator: checks a schema's `jsonld` mapping block.
 *
 * Term values must be absolute IRIs, or compact terms resolvable against a declared `@vocab`. Unknown property names are tolerated (schemas evolve).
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
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * The validation of a `jsonld` mapping block.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdMappingValidator {

	/**
	 * The human-readable errors of a `jsonld` mapping block, empty when it is valid.
	 *
	 * @param array<string, mixed> $jsonld The `jsonld` configuration block.
	 *
	 * @return array<int, string> The errors: `@vocab` first, then `type`, then one per bad property.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public static function errors(array $jsonld): array {
		$vocab = ($jsonld['@vocab'] ?? null);
		$vocabBase = null;
		if (is_string($vocab) === true) {
			$vocabBase = $vocab;
		}

		return array_merge(
			self::vocabErrors(jsonld: $jsonld, vocab: $vocab),
			self::typeErrors(jsonld: $jsonld, vocab: $vocabBase),
			self::propertiesErrors(jsonld: $jsonld, vocab: $vocabBase)
		);
	}//end errors()

	/**
	 * The `@vocab` error: a declared `@vocab` must be an absolute IRI.
	 *
	 * @param array<string, mixed> $jsonld The `jsonld` configuration block.
	 * @param mixed                $vocab  The declared `@vocab` value.
	 *
	 * @return array<int, string> The error, or none.
	 */
	private static function vocabErrors(array $jsonld, mixed $vocab): array {
		if (array_key_exists('@vocab', $jsonld) === true && AbsoluteIri::matches(value: $vocab) === false) {
			return ['@vocab must be an absolute IRI'];
		}

		return [];
	}//end vocabErrors()

	/**
	 * The `type` error: a declared type must be a resolvable term.
	 *
	 * @param array<string, mixed> $jsonld The `jsonld` configuration block.
	 * @param string|null          $vocab  The vocabulary base, or null.
	 *
	 * @return array<int, string> The error, or none.
	 */
	private static function typeErrors(array $jsonld, ?string $vocab): array {
		if (array_key_exists('type', $jsonld) === true
			&& self::isResolvableTerm(value: $jsonld['type'], vocab: $vocab) === false
		) {
			return ['type must be an absolute IRI or a term resolvable against @vocab'];
		}

		return [];
	}//end typeErrors()

	/**
	 * The `properties` errors: the block must be an array of resolvable terms.
	 *
	 * @param array<string, mixed> $jsonld The `jsonld` configuration block.
	 * @param string|null          $vocab  The vocabulary base, or null.
	 *
	 * @return array<int, string> One error per bad entry, in order.
	 */
	private static function propertiesErrors(array $jsonld, ?string $vocab): array {
		if (array_key_exists('properties', $jsonld) === false) {
			return [];
		}

		if (is_array($jsonld['properties']) === false) {
			return ['properties must be an object mapping property names to IRIs'];
		}

		return self::entryErrors(properties: $jsonld['properties'], vocab: $vocab);
	}//end propertiesErrors()

	/**
	 * One error per `properties` entry whose IRI is not a resolvable term, in order.
	 *
	 * @param array<array-key, mixed> $properties The property names mapped to their IRIs.
	 * @param string|null             $vocab      The vocabulary base, or null.
	 *
	 * @return array<int, string> The errors.
	 */
	private static function entryErrors(array $properties, ?string $vocab): array {
		$errors = [];
		foreach ($properties as $property => $iri) {
			if (self::isResolvableTerm(value: $iri, vocab: $vocab) === false) {
				$errors[] = sprintf('properties.%s must be an absolute IRI or a term resolvable against @vocab', (string)$property);
			}
		}

		return $errors;
	}//end entryErrors()

	/**
	 * Whether a value is a resolvable JSON-LD term: an absolute IRI, or a
	 * compact term that resolves against a declared `@vocab`.
	 *
	 * @param mixed       $value The candidate term value.
	 * @param string|null $vocab The declared vocabulary base, or null.
	 *
	 * @return bool True when the term is resolvable.
	 */
	private static function isResolvableTerm(mixed $value, ?string $vocab): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		return AbsoluteIri::matches(value: $value) === true || self::resolvesAgainstVocab(term: $value, vocab: $vocab);
	}//end isResolvableTerm()

	/**
	 * Whether a bare term (no scheme, no whitespace) resolves: only when a `@vocab`
	 * base is declared to resolve it against.
	 *
	 * @param string      $term  The candidate term, not an absolute IRI.
	 * @param string|null $vocab The declared vocabulary base, or null.
	 *
	 * @return bool True when the term resolves against the vocabulary.
	 */
	private static function resolvesAgainstVocab(string $term, ?string $vocab): bool {
		return $vocab !== null && $vocab !== '' && preg_match('/\s/', $term) !== 1;
	}//end resolvesAgainstVocab()
}//end class
