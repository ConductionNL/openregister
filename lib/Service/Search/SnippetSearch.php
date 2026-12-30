<?php

/**
 * SnippetSearch — the search a snippet quotes for: the text as typed and its terms.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

/**
 * The search a snippet is cut for.
 *
 * The terms mark the substring matches; the text as typed goes to the
 * stemmer for a match only it finds.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class SnippetSearch {

	/**
	 * Constructor.
	 *
	 * @param string       $text  The search as typed.
	 * @param list<string> $terms The terms, lower-cased, unique, longest first.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $text,
		public readonly array $terms,
	) {
	}//end __construct()

	/**
	 * Parse a search text into its terms.
	 *
	 * A term is a word of at least two characters, without surrounding quotes
	 * or wildcards. The terms are lower-cased, unique and sorted longest first,
	 * so a longer term is marked before its part.
	 *
	 * @param string $search The search as typed.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public static function parse(string $search): self {
		$terms = [];
		foreach (self::words(search: $search) as $term) {
			$term = trim($term, '"\'*%');
			if (mb_strlen($term) >= 2) {
				$terms[$term] = true;
			}
		}

		// A numeric term becomes an integer array key; the terms are strings again here.
		$terms = array_map('strval', array_keys($terms));
		usort($terms, static fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));

		return new self(text: $search, terms: $terms);
	}//end parse()

	/**
	 * The lower-cased words of the search text, split on whitespace.
	 *
	 * @param string $search The search text.
	 *
	 * @return list<string> The words, empty when the text cannot be split.
	 */
	private static function words(string $search): array {
		$words = preg_split('/\s+/u', mb_strtolower(trim($search)));
		if ($words === false) {
			return [];
		}

		return $words;
	}//end words()
}//end class
