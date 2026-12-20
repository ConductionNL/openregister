<?php

/**
 * JsonLdMappingValidator - the faults of a schema's `jsonld` mapping block
 *
 * Split out of JsonLdContextService: a declared `@vocab` must be an absolute
 * IRI, and the type and every mapped property must resolve to one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * Lists what is wrong with a `jsonld` mapping block.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdMappingValidator {
	/**
	 * The validation errors of a `jsonld` mapping block.
	 *
	 * @param array<string, mixed> $jsonld The `jsonld` configuration block.
	 *
	 * @return array<int, string> A list of human-readable validation errors (empty when valid).
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function errors(array $jsonld): array {
		$vocab = ($jsonld['@vocab'] ?? null);
		$vocabBase = null;
		if (is_string($vocab) === true) {
			$vocabBase = $vocab;
		}

		return array_merge(
			$this->vocabErrors(jsonld: $jsonld, vocab: $vocab),
			$this->typeErrors(jsonld: $jsonld, vocab: $vocabBase),
			$this->propertiesErrors(jsonld: $jsonld, vocab: $vocabBase)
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
	private function vocabErrors(array $jsonld, mixed $vocab): array {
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
	private function typeErrors(array $jsonld, ?string $vocab): array {
		if (array_key_exists('type', $jsonld) === true
			&& $this->isResolvableTerm(value: $jsonld['type'], vocab: $vocab) === false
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
	private function propertiesErrors(array $jsonld, ?string $vocab): array {
		if (array_key_exists('properties', $jsonld) === false) {
			return [];
		}

		if (is_array($jsonld['properties']) === false) {
			return ['properties must be an object mapping property names to IRIs'];
		}

		return $this->unresolvablePropertyErrors(properties: $jsonld['properties'], vocab: $vocab);
	}//end propertiesErrors()

	/**
	 * One error per property mapping that is not a resolvable term.
	 *
	 * @param array<mixed> $properties The `properties` mapping block.
	 * @param string|null  $vocab      The vocabulary base, or null.
	 *
	 * @return array<int, string> The errors, in order.
	 */
	private function unresolvablePropertyErrors(array $properties, ?string $vocab): array {
		$errors = [];
		foreach ($properties as $property => $iri) {
			if ($this->isResolvableTerm(value: $iri, vocab: $vocab) === false) {
				$errors[] = sprintf(
					'properties.%s must be an absolute IRI or a term resolvable against @vocab',
					(string)$property
				);
			}
		}

		return $errors;
	}//end unresolvablePropertyErrors()

	/**
	 * Whether a value is a resolvable JSON-LD term: an absolute IRI, or a
	 * compact term that resolves against a declared `@vocab`.
	 *
	 * @param mixed $value The candidate term value.
	 * @param string|null $vocab The declared vocabulary base, or null.
	 *
	 * @return bool True when the term is resolvable.
	 */
	private function isResolvableTerm(mixed $value, ?string $vocab): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		if (AbsoluteIri::matches(value: $value) === true) {
			return true;
		}

		// A bare term (no scheme, no whitespace) is acceptable only when a
		// @vocab base is declared to resolve it against.
		return $this->resolvesAgainstVocab(value: $value, vocab: $vocab);
	}//end isResolvableTerm()

	/**
	 * Whether a bare term resolves against a declared, non-empty `@vocab`.
	 *
	 * @param string      $value The term.
	 * @param string|null $vocab The declared vocabulary base, or null.
	 *
	 * @return bool True when a vocabulary is declared and the term has no whitespace.
	 */
	private function resolvesAgainstVocab(string $value, ?string $vocab): bool {
		return $vocab !== null && $vocab !== '' && preg_match('/\s/', $value) !== 1;
	}//end resolvesAgainstVocab()
}//end class
