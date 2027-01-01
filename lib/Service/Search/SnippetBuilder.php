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
		$query = SnippetSearch::parse(search: $search);
		if ($query->terms === []) {
			return null;
		}

		// Only string values are quoted; the caller's read check runs lazily, until the first match.
		$strings  = array_intersect_key($properties, array_filter($object, 'is_string'));
		$readable = self::readableProperties(properties: $strings, mayRead: $mayRead);

		return $this->firstPassage(values: self::quotableValues(object: $object, names: $readable), query: $query);
	}//end forProperty()

	/**
	 * The snippet of the first value a term occurs in, or null.
	 *
	 * @param iterable<string, string> $values Value by property name, in schema order.
	 * @param SnippetSearch            $query  The search, with at least one term.
	 *
	 * @return array{source: string, property: string, text: string}|null
	 */
	private function firstPassage(iterable $values, SnippetSearch $query): ?array {
		foreach ($values as $name => $value) {
			$text = $this->passage(text: $value, query: $query);
			if ($text !== null) {
				return ['source' => 'property', 'property' => $name, 'text' => $text];
			}
		}

		return null;
	}//end firstPassage()

	/**
	 * The string values of the given properties, in schema order.
	 *
	 * @param array<string, mixed>   $object     The object's property values.
	 * @param iterable<string>        $names      The names of the properties that may be quoted, in schema order.
	 *
	 * @return \Generator<string, string> Value by property name.
	 */
	private static function quotableValues(array $object, iterable $names): \Generator {
		foreach ($names as $name) {
			$value = ($object[$name] ?? null);
			if (is_string($value) === true) {
				yield $name => $value;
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

		$text = $this->passage(text: $source->text, query: SnippetSearch::parse(search: $search));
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
	 * The properties that may be quoted at all: allowed by their definition and readable by the caller.
	 *
	 * @param array<string, mixed>        $properties The property definitions, in schema order.
	 * @param callable(string): bool|null $mayRead    Whether the caller may read a property; null reads all.
	 *
	 * @return \Generator<int, string> The property names, in schema order.
	 */
	private static function readableProperties(array $properties, ?callable $mayRead): \Generator {
		foreach ($properties as $name => $definition) {
			if (self::quotableDefinition(definition: $definition) === true && self::mayReadProperty(name: (string)$name, mayRead: $mayRead) === true) {
				yield (string)$name;
			}
		}
	}//end readableProperties()

	/**
	 * Whether the caller may read a property; without a check every property is readable.
	 *
	 * @param string                      $name    The property name.
	 * @param callable(string): bool|null $mayRead Whether the caller may read a property; null reads all.
	 *
	 * @return bool True when the property may be quoted.
	 */
	private static function mayReadProperty(string $name, ?callable $mayRead): bool {
		return $mayRead === null || $mayRead($name) === true;
	}//end mayReadProperty()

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
	 * The marked, escaped window around the first match, or null when no term occurs.
	 *
	 * @param string        $text  The text to quote from.
	 * @param SnippetSearch $query The search.
	 *
	 * @return string|null
	 */
	private function passage(string $text, SnippetSearch $query): ?string {
		$text = trim((string)preg_replace('/\s+/u', ' ', $text));
		$first = self::firstMatch(text: $text, terms: $query->terms);
		if ($first === null) {
			return $this->stemmedPassage(text: $text, search: $query->text);
		}

		if (mb_strlen($text) <= self::MAX_LENGTH) {
			return $this->mark(text: $text, terms: $query->terms);
		}

		[$prefix, $window, $suffix] = self::window(text: $text, first: $first);

		return $prefix . $this->mark(text: $window, terms: $query->terms) . $suffix;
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
		$pieces = preg_split($this->termPattern(terms: $terms), $text, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($pieces === false) {
			return $this->escape(text: $text);
		}

		$marked = '';
		foreach ($pieces as $index => $piece) {
			$escaped = $this->escape(text: $piece);
			if ($index % 2 === 1) {
				$escaped = '<mark>' . $escaped . '</mark>';
			}

			$marked .= $escaped;
		}

		return $marked;
	}//end mark()

	/**
	 * The pattern that matches any of the terms, case-insensitively, as one captured group.
	 *
	 * @param list<string> $terms The terms, longest first.
	 *
	 * @return string
	 */
	private function termPattern(array $terms): string {
		return '/(' . implode('|', array_map(static fn (string $term): string => preg_quote($term, '/'), $terms)) . ')/iu';
	}//end termPattern()

	/**
	 * Escape a text for HTML.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function escape(string $text): string {
		return htmlspecialchars($text, (ENT_QUOTES | ENT_HTML5), 'UTF-8');
	}//end escape()
}//end class
