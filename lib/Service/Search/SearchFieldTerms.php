<?php

/**
 * OpenRegister SearchFieldTerms
 *
 * Reads the field-qualified terms of a search (`behandelaar:me`) and resolves
 * each field name to one property of the schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Schemas\PropertyTitles;

/**
 * Splits a search term into property filters and the words that remain.
 *
 * A field name resolves through the property's technical name and through its
 * name in the active language (`titles`, the tag and then its base language).
 * A property with no name in that language resolves by its technical name
 * only. There is no second vocabulary: the names searched are the names the
 * schema already shows its readers.
 *
 * A `name:value` word whose name resolves to no property stays a word, so a
 * search for `https://example.org` or `12:30` means what it meant before. A
 * name that resolves to more than one property is refused, naming them. A
 * field term is a filter and so combines with the rest of the term by AND
 * only: next to `OR`, `NOT` or a bracket it is refused, never guessed.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class SearchFieldTerms {
	/**
	 * A field term: a name, a colon and a bare or quoted value, standing alone.
	 *
	 * @var string
	 */
	private const FIELD_TERM = '/(?<=^|\s)([\p{L}_][\p{L}\p{N}_-]*):("[^"]*"|[^\s"()]+)(?=\s|$)/u';

	/**
	 * Words that make a term more than a conjunction.
	 *
	 * @var string
	 */
	private const NOT_A_CONJUNCTION = '/(?:^|\s)(?:OR|NOT)(?:\s|$)|[()]/';

	/**
	 * Split a search term into the property filters it names and the words left.
	 *
	 * @param string      $search     The raw search term.
	 * @param array       $properties The schema's property definitions, keyed by name.
	 * @param string|null $language   The active language tag, or null when none is known.
	 *
	 * @throws SearchTermSyntaxException When a name is ambiguous, named twice, or sits in an OR, NOT or group.
	 *
	 * @return SearchFieldTermsResult The filters and the remaining term.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function split(string $search, array $properties, ?string $language): SearchFieldTermsResult {
		$filters = [];
		$spans   = [];
		foreach ($this->candidates(search: $search) as $candidate) {
			$property = $this->resolve(candidate: $candidate, properties: $properties, language: $language, search: $search);
			if ($property === null) {
				continue;
			}

			if (array_key_exists($property, $filters) === true) {
				throw new SearchTermSyntaxException(
					reason: "The field '{$candidate['name']}' is named twice",
					position: $candidate['position'],
					term: $search
				);
			}

			$filters[$property] = $candidate['value'];
			$spans[] = $candidate;
		}

		if ($filters === []) {
			return new SearchFieldTermsResult(filters: [], remaining: $search);
		}

		$remaining = $this->remainingTerm(search: $search, spans: $spans);
		if (preg_match(self::NOT_A_CONJUNCTION, $remaining) === 1) {
			throw new SearchTermSyntaxException(
				reason: 'A field term combines with the rest of the search by AND only',
				position: $spans[0]['position'],
				term: $search
			);
		}

		return new SearchFieldTermsResult(filters: $filters, remaining: $remaining);
	}//end split()

	/**
	 * The `name:value` words of the term that stand outside a quoted phrase.
	 *
	 * @param string $search The raw search term.
	 *
	 * @return array<int, array{name: string, value: string, position: int, offset: int, length: int}> The candidates.
	 */
	private function candidates(string $search): array {
		if (str_contains($search, ':') === false
			|| preg_match_all(self::FIELD_TERM, $search, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === 0
		) {
			return [];
		}

		$candidates = [];
		foreach ($matches as $match) {
			$offset = $match[0][1];
			// An odd number of quotes before the word puts it inside a phrase.
			if ((substr_count(substr($search, 0, $offset), '"') % 2) === 1) {
				continue;
			}

			$candidates[] = [
				'name' => $match[1][0],
				'value' => trim($match[2][0], '"'),
				'position' => (mb_strlen(substr($search, 0, $offset)) + 1),
				'offset' => $offset,
				'length' => strlen($match[0][0]),
			];
		}

		return $candidates;
	}//end candidates()

	/**
	 * The one property a candidate's name resolves to, or null when it names none.
	 *
	 * @param array{name: string, value: string, position: int, offset: int, length: int} $candidate  The field term.
	 * @param array                                                                       $properties The property definitions.
	 * @param string|null                                                                 $language   The active language.
	 * @param string                                                                      $search     The raw term, for a refusal.
	 *
	 * @throws SearchTermSyntaxException When the name resolves to more than one property, or the value is empty.
	 *
	 * @return string|null The property name.
	 */
	private function resolve(array $candidate, array $properties, ?string $language, string $search): ?string {
		$wanted  = mb_strtolower($candidate['name']);
		$matches = [];
		foreach ($properties as $name => $property) {
			$name = (string) $name;
			if (mb_strtolower($name) === $wanted || $this->labelMatches(property: $property, language: $language, wanted: $wanted) === true) {
				$matches[] = $name;
			}
		}

		if (count($matches) > 1) {
			throw new SearchTermSyntaxException(
				reason: "The field '{$candidate['name']}' names more than one property (" . implode(', ', $matches) . ')',
				position: $candidate['position'],
				term: $search
			);
		}

		if ($matches !== [] && trim($candidate['value']) === '') {
			throw new SearchTermSyntaxException(reason: "The field '{$candidate['name']}' needs a value", position: $candidate['position'], term: $search);
		}

		return ($matches[0] ?? null);
	}//end resolve()

	/**
	 * Whether a property's name in the active language is the wanted name.
	 *
	 * @param mixed       $property The property definition.
	 * @param string|null $language The active language.
	 * @param string      $wanted   The typed name, lower case.
	 *
	 * @return bool
	 */
	private function labelMatches(mixed $property, ?string $language, string $wanted): bool {
		if ($language === null || is_array($property) === false || is_array($property[PropertyTitles::KEY] ?? null) === false) {
			return false;
		}

		$titles = array_change_key_case($property[PropertyTitles::KEY], CASE_LOWER);
		$tag    = strtolower($language);
		foreach ([$tag, explode('-', $tag)[0]] as $candidateTag) {
			if (is_string($titles[$candidateTag] ?? null) === true && $titles[$candidateTag] !== '') {
				return mb_strtolower($titles[$candidateTag]) === $wanted;
			}
		}

		return false;
	}//end labelMatches()

	/**
	 * The term without the resolved field terms, and without an AND they leave dangling.
	 *
	 * @param string                                                                                 $search The raw term.
	 * @param array<int, array{name: string, value: string, position: int, offset: int, length: int}> $spans  The resolved field terms.
	 *
	 * @return string The remaining term, trimmed; empty when nothing is left.
	 */
	private function remainingTerm(string $search, array $spans): string {
		foreach (array_reverse($spans) as $span) {
			$search = substr_replace($search, ' ', $span['offset'], $span['length']);
		}

		$words = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);
		$kept  = [];
		foreach ($words as $word) {
			// An AND at the start, or after another AND, joined a field term that is gone.
			if ($word === 'AND' && ($kept === [] || end($kept) === 'AND')) {
				continue;
			}

			$kept[] = $word;
		}

		if (end($kept) === 'AND') {
			array_pop($kept);
		}

		return implode(' ', $kept);
	}//end remainingTerm()
}//end class
