<?php

/**
 * SnippetBuilder — the passage of a search hit, quoted only from what the reader may see.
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
 * Builds `@self.snippet` for a property hit or a content hit.
 *
 * The passage is at most 300 characters around the first matched term,
 * HTML-escaped, with the matched terms wrapped in `<mark>`, the only markup it
 * carries. A property hit never quotes a property declared write-only or
 * encrypted, nor one the caller may not read. A content hit is quoted only
 * from an anonymised copy whose verdict is `clean`, which is published and
 * which the caller may read; anything else gives no snippet.
 *
 * The window is cut around the first substring match, which also marks a
 * term inside a compound (`vergunning` in `omgevingsvergunning`, which the
 * stemmer does not split). When no substring matches and a
 * {@see StemmedHeadline} is given, PostgreSQL's `ts_headline` with the saved
 * text search configuration marks what only the stemmer matched
 * (`omgevingsvergunningen` finds `omgevingsvergunning`), and the window is cut
 * around its first mark.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class SnippetBuilder {

	/**
	 * The longest passage, in characters, before escaping and marking.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 300;

	/**
	 * The only verdict under which a content passage may be quoted.
	 *
	 * @var string
	 */
	public const CLEAN_VERDICT = 'clean';

	/**
	 * Constructor.
	 *
	 * @param StemmedHeadline|null $headline Marks a match only the stemmer finds; null quotes substring matches only.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?StemmedHeadline $headline = null,
	) {
	}//end __construct()

	/**
	 * The snippet of the first readable property whose value matches the search, or null.
	 *
	 * @param string                              $search     The search text.
	 * @param array<string, mixed>                $object     The object's property values.
	 * @param array<string, array<string, mixed>> $properties The schema's property definitions, in schema order.
	 * @param callable(string): bool|null         $mayRead    Whether the caller may read a property; null reads all.
	 *
	 * @return array{source: string, property: string, text: string}|null
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function forProperty(string $search, array $object, array $properties, ?callable $mayRead = null): ?array {
		$terms = $this->terms(search: $search);
		$values = $this->quotableValues(object: $object, properties: $properties, mayRead: $mayRead);

		if ($terms === []) {
			return null;
		}

		return $this->firstPassage(values: $values, terms: $terms, search: $search);
	}//end forProperty()

	/**
	 * The snippet of the first value a term occurs in, or null.
	 *
	 * @param iterable<string, string> $values Value by property name, in schema order.
	 * @param list<string>             $terms  The terms, not empty.
	 * @param string                   $search The search as typed, for the stemmed passage.
	 *
	 * @return array{source: string, property: string, text: string}|null
	 */
	private function firstPassage(iterable $values, array $terms, string $search): ?array {
		foreach ($values as $name => $value) {
			$text = $this->passage(text: $value, terms: $terms, search: $search);
			if ($text !== null) {
				return ['source' => 'property', 'property' => $name, 'text' => $text];
			}
		}

		return null;
	}//end firstPassage()

	/**
	 * The string values of the properties that may be quoted, in schema order.
	 *
	 * @param array<string, mixed>                $object     The object's property values.
	 * @param array<string, array<string, mixed>> $properties The schema's property definitions, in schema order.
	 * @param callable(string): bool|null         $mayRead    Whether the caller may read a property; null reads all.
	 *
	 * @return \Generator<string, string> Value by property name.
	 */
	private function quotableValues(array $object, array $properties, ?callable $mayRead): \Generator {
		foreach ($properties as $name => $definition) {
			$value = ($object[$name] ?? null);
			if (is_string($value) === true && $this->mayQuote(name: (string)$name, definition: $definition, mayRead: $mayRead) === true) {
				yield (string)$name => $value;
			}
		}
	}//end quotableValues()

	/**
	 * The snippet of a content hit, or null when its file may not be quoted or it does not match.
	 *
	 * @param string               $search The search text.
	 * @param ContentSnippetSource $source The chunk and its file's facts.
	 *
	 * @return array{source: string, fileId: int, text: string}|null
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function forContent(string $search, ContentSnippetSource $source): ?array {
		if (self::quotable(source: $source) === false) {
			return null;
		}

		$text = $this->passage(text: $source->text, terms: $this->terms(search: $search), search: $search);
		if ($text === null) {
			return null;
		}

		return ['source' => 'content', 'fileId' => $source->fileId, 'text' => $text];
	}//end forContent()

	/**
	 * Whether a content hit's file may be quoted: a clean, published anonymised copy the caller may read.
	 *
	 * @param ContentSnippetSource $source The chunk and its file's facts.
	 *
	 * @return bool
	 */
	private static function quotable(ContentSnippetSource $source): bool {
		return $source->anonymisedCopy === true
			&& $source->verdict === self::CLEAN_VERDICT
			&& $source->published === true
			&& $source->readableByCaller === true;
	}//end quotable()

	/**
	 * Whether a property may be quoted at all.
	 *
	 * @param string                      $name       The property name.
	 * @param mixed                       $definition The property definition.
	 * @param callable(string): bool|null $mayRead    Whether the caller may read a property.
	 *
	 * @return bool
	 */
	private function mayQuote(string $name, mixed $definition, ?callable $mayRead): bool {
		return self::quotableDefinition(definition: $definition) === true && ($mayRead === null || $mayRead($name) === true);
	}//end mayQuote()

	/**
	 * Whether a property definition allows quoting: neither write-only nor encrypted.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 */
	private static function quotableDefinition(mixed $definition): bool {
		return is_array($definition) === true
			&& ($definition['writeOnly'] ?? false) !== true
			&& ($definition['x-openregister-encrypted'] ?? false) !== true;
	}//end quotableDefinition()

	/**
	 * The search terms, lower-cased, unique, longest first so a longer term is marked before its part.
	 *
	 * @param string $search The search text.
	 *
	 * @return list<string>
	 */
	private function terms(string $search): array {
		$terms = [];
		foreach ($this->words(search: $search) as $term) {
			$term = trim($term, '"\'*%');
			if (mb_strlen($term) >= 2) {
				$terms[$term] = true;
			}
		}

		// A numeric term becomes an integer array key; the terms are strings again here.
		$terms = array_map('strval', array_keys($terms));
		usort($terms, static fn (string $left, string $right): int => mb_strlen($right) <=> mb_strlen($left));

		return $terms;
	}//end terms()

	/**
	 * The lower-cased words of the search text, split on whitespace.
	 *
	 * @param string $search The search text.
	 *
	 * @return list<string> The words, empty when the text cannot be split.
	 */
	private function words(string $search): array {
		$words = preg_split('/\s+/u', mb_strtolower(trim($search)));
		if ($words === false) {
			return [];
		}

		return $words;
	}//end words()

	/**
	 * The marked, escaped window around the first match, or null when no term occurs.
	 *
	 * @param string       $text   The text to quote from.
	 * @param list<string> $terms  The terms.
	 * @param string       $search The search as typed, for the stemmed passage.
	 *
	 * @return string|null
	 */
	private function passage(string $text, array $terms, string $search = ''): ?string {
		$text = trim((string)preg_replace('/\s+/u', ' ', $text));
		$first = self::firstMatch(text: $text, terms: $terms);
		if ($first === null) {
			return $this->stemmedPassage(text: $text, search: $search);
		}

		if (mb_strlen($text) <= self::MAX_LENGTH) {
			return $this->mark(text: $text, terms: $terms);
		}

		[$prefix, $window, $suffix] = self::window(text: $text, first: $first);

		return $prefix . $this->mark(text: $window, terms: $terms) . $suffix;
	}//end passage()

	/**
	 * The character position of the earliest term in the text, or null when none occurs.
	 *
	 * @param string       $text  The text.
	 * @param list<string> $terms The terms.
	 *
	 * @return int|null
	 */
	private static function firstMatch(string $text, array $terms): ?int {
		$positions = array_filter(
			array_map(static fn (string $term): int|false => mb_stripos($text, $term), $terms),
			static fn (int|false $position): bool => $position !== false
		);

		if ($positions === []) {
			return null;
		}

		return min($positions);
	}//end firstMatch()

	/**
	 * Cut a text longer than MAX_LENGTH around a position, with an ellipsis where it was cut.
	 *
	 * Room for an ellipsis on both sides keeps the quoted text within the bound.
	 *
	 * @param string $text  The text, longer than MAX_LENGTH.
	 * @param int    $first The position the window is cut around.
	 *
	 * @return array{0: string, 1: string, 2: string} The prefix, the window and the suffix.
	 */
	private static function window(string $text, int $first): array {
		$length = mb_strlen($text);
		$size = (self::MAX_LENGTH - 2);
		$start = max(0, min($first - intdiv($size, 3), $length - $size));
		$prefix = '';
		if ($start > 0) {
			$prefix = '…';
		}

		$suffix = '';
		if ($start + $size < $length) {
			$suffix = '…';
		}

		return [$prefix, mb_substr($text, $start, $size), $suffix];
	}//end window()

	/**
	 * The passage around the first match only the stemmer finds, from the headline; null without one.
	 *
	 * @param string $text   The text, whitespace already collapsed.
	 * @param string $search The search as typed.
	 *
	 * @return string|null The marked, escaped passage, or null.
	 */
	private function stemmedPassage(string $text, string $search): ?string {
		if ($this->headline === null || $text === '') {
			return null;
		}

		return $this->headline->passage(text: $text, search: $search, maxLength: self::MAX_LENGTH);
	}//end stemmedPassage()

	/**
	 * Escape a text and wrap every occurrence of a term in `<mark>`.
	 *
	 * The text is split on the terms first and each piece escaped on its own,
	 * so the marks are the only markup and a term can never match inside an
	 * escape sequence.
	 *
	 * @param string       $text  The text.
	 * @param list<string> $terms The terms, longest first.
	 *
	 * @return string
	 */
	private function mark(string $text, array $terms): string {
		$pattern = '/(' . implode('|', array_map(static fn (string $term): string => preg_quote($term, '/'), $terms)) . ')/iu';
		$pieces = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($pieces === false) {
			return htmlspecialchars($text, (ENT_QUOTES | ENT_HTML5), 'UTF-8');
		}

		$marked = '';
		foreach ($pieces as $index => $piece) {
			$escaped = htmlspecialchars($piece, (ENT_QUOTES | ENT_HTML5), 'UTF-8');
			if ($index % 2 === 1) {
				$escaped = '<mark>' . $escaped . '</mark>';
			}

			$marked .= $escaped;
		}

		return $marked;
	}//end mark()
}//end class
