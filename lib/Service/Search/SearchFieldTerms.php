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
			$property = $this->resolve(candidate: $candidate, properties: $properties, language: $language);
			if ($property === null) {
				continue;
			}

			self::refuseRepeat(filters: $filters, property: $property, candidate: $candidate);
			$filters[$property] = $candidate['value'];
			$spans[] = $candidate;
		}

		if ($filters === []) {
			return new SearchFieldTermsResult(filters: [], remaining: $search);
		}

		$remaining = $this->remainingTerm(search: $search, spans: $spans);
		self::refuseOtherOperators(remaining: $remaining, first: $spans[0]);

		return new SearchFieldTermsResult(filters: $filters, remaining: $remaining);
	}//end split()

	/**
	 * Refuse a property that an earlier field term of the search already filters on.
	 *
	 * @param array<string, string>                                                       $filters   The filters so far, by property.
	 * @param string                                                                      $property  The property the candidate resolves to.
	 * @param array{name: string, value: string, position: int, offset: int, length: int, term: string} $candidate The field term.
	 *
	 * @throws SearchTermSyntaxException When the property is named twice.
	 *
	 * @return void
	 */
	private static function refuseRepeat(array $filters, string $property, array $candidate): void {
		if (array_key_exists($property, $filters) === true) {
			throw new SearchTermSyntaxException(
				reason: "The field '{$candidate['name']}' is named twice",
				position: $candidate['position'],
				term: $candidate['term']
			);
		}
	}//end refuseRepeat()

	/**
	 * Refuse field terms next to an OR, a NOT or a bracket: a field term combines by AND only.
	 *
	 * @param string                                                                      $remaining The term without its field terms.
	 * @param array{name: string, value: string, position: int, offset: int, length: int, term: string} $first     The first resolved field term.
	 *
	 * @throws SearchTermSyntaxException When the rest of the term is more than a conjunction.
	 *
	 * @return void
	 */
	private static function refuseOtherOperators(string $remaining, array $first): void {
		if (preg_match(self::NOT_A_CONJUNCTION, $remaining) === 1) {
			throw new SearchTermSyntaxException(
				reason: 'A field term combines with the rest of the search by AND only',
				position: $first['position'],
				term: $first['term']
			);
		}
	}//end refuseOtherOperators()

	/**
	 * The `name:value` words of the term that stand outside a quoted phrase.
	 *
	 * @param string $search The raw search term.
	 *
	 * @return array<int, array{name: string, value: string, position: int, offset: int, length: int, term: string}> The candidates.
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
				'term' => $search,
			];
		}

		return $candidates;
	}//end candidates()

	/**
	 * The one property a candidate's name resolves to, or null when it names none.
	 *
	 * @param array{name: string, value: string, position: int, offset: int, length: int, term: string} $candidate  The field term.
	 * @param array                                                                       $properties The property definitions.
	 * @param string|null                                                                 $language   The active language.
	 *
	 * @throws SearchTermSyntaxException When the name resolves to more than one property, or the value is empty.
	 *
	 * @return string|null The property name.
	 */
	private function resolve(array $candidate, array $properties, ?string $language): ?string {
		$matches = $this->propertiesNamed(wanted: mb_strtolower($candidate['name']), properties: $properties, language: $language);
		self::refuseUnclear(matches: $matches, candidate: $candidate);

		return ($matches[0] ?? null);
	}//end resolve()

	/**
	 * Refuse a name that resolves to more than one property, and a resolved name without a value.
	 *
	 * @param array<int, string>                                                          $matches   The properties the name resolves to.
	 * @param array{name: string, value: string, position: int, offset: int, length: int, term: string} $candidate The field term.
	 *
	 * @throws SearchTermSyntaxException When the name is ambiguous or the value is empty.
	 *
	 * @return void
	 */
	private static function refuseUnclear(array $matches, array $candidate): void {
		if (count($matches) > 1) {
			throw new SearchTermSyntaxException(
				reason: "The field '{$candidate['name']}' names more than one property (" . implode(', ', $matches) . ')',
				position: $candidate['position'],
				term: $candidate['term']
			);
		}

		if ($matches !== [] && trim($candidate['value']) === '') {
			throw new SearchTermSyntaxException(
				reason: "The field '{$candidate['name']}' needs a value",
				position: $candidate['position'],
				term: $candidate['term']
			);
		}
	}//end refuseUnclear()

	/**
	 * The properties whose technical name or name in the active language is the wanted name.
	 *
	 * @param string      $wanted     The typed name, lower case.
	 * @param array       $properties The property definitions.
	 * @param string|null $language   The active language.
	 *
	 * @return array<int, string> The property names, in schema order.
	 */
	private function propertiesNamed(string $wanted, array $properties, ?string $language): array {
		$matches = [];
		foreach ($properties as $name => $property) {
			$name = (string) $name;
			if (mb_strtolower($name) === $wanted || $this->labelMatches(property: $property, language: $language, wanted: $wanted) === true) {
				$matches[] = $name;
			}
		}

		return $matches;
	}//end propertiesNamed()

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
		$titles = self::titles(property: $property);
		if ($language === null || $titles === null) {
			return false;
		}

		$label = self::label(titles: $titles, language: $language);

		return $label !== null && mb_strtolower($label) === $wanted;
	}//end labelMatches()

	/**
	 * A property's names by lower-case language tag, or null when it declares none.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return array<string, mixed>|null The names.
	 */
	private static function titles(mixed $property): ?array {
		if (is_array($property) === false || is_array($property[PropertyTitles::KEY] ?? null) === false) {
			return null;
		}

		return array_change_key_case($property[PropertyTitles::KEY], CASE_LOWER);
	}//end titles()

	/**
	 * A property's name in a language: under the language tag, else under its base language.
	 *
	 * @param array<string, mixed> $titles   The property's names, by lower-case language tag.
	 * @param string               $language The language tag.
	 *
	 * @return string|null The name, or null when it has none in that language.
	 */
	private static function label(array $titles, string $language): ?string {
		$tag = strtolower($language);
		foreach ([$tag, explode('-', $tag)[0]] as $candidateTag) {
			if (is_string($titles[$candidateTag] ?? null) === true && $titles[$candidateTag] !== '') {
				return $titles[$candidateTag];
			}
		}

		return null;
	}//end label()

	/**
	 * The term without the resolved field terms, and without an AND they leave dangling.
	 *
	 * @param string                                                                                 $search The raw term.
	 * @param array<int, array{name: string, value: string, position: int, offset: int, length: int, term: string}> $spans  The resolved field terms.
	 *
	 * @return string The remaining term, trimmed; empty when nothing is left.
	 */
	private function remainingTerm(string $search, array $spans): string {
		foreach (array_reverse($spans) as $span) {
			$search = substr_replace($search, ' ', $span['offset'], $span['length']);
		}

		return implode(' ', self::withoutDanglingAnd(words: preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY)));
	}//end remainingTerm()

	/**
	 * The words without an AND at the start, after another AND, or at the end.
	 *
	 * @param array<int, string> $words The words of the term.
	 *
	 * @return array<int, string> The words kept.
	 */
	private static function withoutDanglingAnd(array $words): array {
		$kept = [];
		foreach ($words as $word) {
			if (self::joinsAGoneTerm(word: $word, kept: $kept) === false) {
				$kept[] = $word;
			}
		}

		if (end($kept) === 'AND') {
			array_pop($kept);
		}

		return $kept;
	}//end withoutDanglingAnd()

	/**
	 * Whether a word is an AND at the start, or after another AND: it joined a field term that is gone.
	 *
	 * @param string             $word The word.
	 * @param array<int, string> $kept The words kept before it.
	 *
	 * @return bool True when the word is dropped.
	 */
	private static function joinsAGoneTerm(string $word, array $kept): bool {
		return $word === 'AND' && ($kept === [] || end($kept) === 'AND');
	}//end joinsAGoneTerm()
}//end class
