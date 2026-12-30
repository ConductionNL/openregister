<?php

/**
 * OpenRegister SearchTermTokenizer
 *
 * Splits a full-text search term into the tokens SearchTermParser reads.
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

/**
 * The lexical half of the search-term grammar: words, quoted phrases, brackets,
 * the upper-case keywords and leading or trailing wildcards, each token with its
 * 1-based position. SearchTermParser builds the boolean tree from these tokens.
 *
 * A token is an array with `type`, `value`, `position`, `leading` and `trailing`.
 */
final class SearchTermTokenizer {
	/**
	 * Token type for a literal word or quoted phrase.
	 */
	public const TOKEN_TERM = 'term';

	/**
	 * Token type for an opening bracket.
	 */
	public const TOKEN_OPEN = 'open';

	/**
	 * Token type for a closing bracket.
	 */
	public const TOKEN_CLOSE = 'close';

	/**
	 * The boolean keywords, upper case only.
	 *
	 * @var string[]
	 */
	public const KEYWORDS = ['AND', 'OR', 'NOT'];

	/**
	 * The bracket characters, each with its token type.
	 *
	 * @var array<string, string>
	 */
	private const BRACKETS = ['(' => self::TOKEN_OPEN, ')' => self::TOKEN_CLOSE];

	/**
	 * Characters other than whitespace that end a bare word.
	 *
	 * @var string[]
	 */
	private const WORD_BREAKS = ['(', ')', '"'];

	/**
	 * Split the term into tokens, each carrying its 1-based position.
	 *
	 * @param string $term The raw search term.
	 *
	 * @throws SearchTermSyntaxException When a quote is never closed or a wildcard stands alone.
	 *
	 * @return array<int, array{type: string, value: string, position: int, leading: bool, trailing: bool}> The tokens.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 */
	public function tokens(string $term): array {
		$tokens = [];
		$run = new TokenizeRun(term: $term, length: mb_strlen($term));
		$index = 0;

		while ($index < $run->length) {
			[$token, $index] = $this->tokenAt(run: $run, index: $index);
			if ($token !== null) {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}//end tokens()

	/**
	 * Read the token starting at one offset, and where the next one may start.
	 *
	 * @param TokenizeRun $run   The tokenize pass.
	 * @param int         $index Offset to read at.
	 *
	 * @throws SearchTermSyntaxException When the term is malformed at this offset.
	 *
	 * @return array{0: array{type: string, value: string, position: int, leading: bool, trailing: bool}|null, 1: int}
	 *     The token (null for whitespace) and the next offset.
	 */
	private function tokenAt(TokenizeRun $run, int $index): array {
		$character = mb_substr($run->term, $index, 1);

		if (trim($character) === '') {
			return [null, ($index + 1)];
		}

		if (isset(self::BRACKETS[$character]) === true) {
			return [$this->markerToken(marker: $character, position: ($index + 1)), ($index + 1)];
		}

		if ($character === '"') {
			$token = $this->readPhrase(run: $run, index: $index);
			// Skip past the closing quote; readPhrase() proved it exists.
			return [$token, (mb_strpos($run->term, '"', ($index + 1)) + 1)];
		}

		$token = $this->readWord(run: $run, index: $index);
		return [$token, $this->wordEnd(run: $run, index: $index)];
	}//end tokenAt()

	/**
	 * Build a term token, with neither wildcard flag set.
	 *
	 * A wildcarded word sets its flags on the returned array; see readWord().
	 *
	 * @param string $value    The literal text.
	 * @param int    $position 1-based position in the term.
	 *
	 * @return array{type: string, value: string, position: int, leading: bool, trailing: bool}
	 */
	private function termToken(string $value, int $position): array {
		return [
			'type' => self::TOKEN_TERM,
			'value' => $value,
			'position' => $position,
			'leading' => false,
			'trailing' => false,
		];
	}//end termToken()

	/**
	 * Build a bracket or keyword token: the marker is its value, and its type
	 * is the bracket's token type or the keyword itself.
	 *
	 * @param string $marker   The bracket character or the keyword.
	 * @param int    $position 1-based position in the term.
	 *
	 * @return array{type: string, value: string, position: int, leading: bool, trailing: bool}
	 */
	private function markerToken(string $marker, int $position): array {
		$token = $this->termToken(value: $marker, position: $position);
		$token['type'] = (self::BRACKETS[$marker] ?? $marker);

		return $token;
	}//end markerToken()

	/**
	 * Read a quoted phrase starting at the opening quote.
	 *
	 * A `*` inside quotes is a literal asterisk: the quotes are what the user
	 * reaches for to say "this exact run of characters".
	 *
	 * @param TokenizeRun $run   The tokenize pass.
	 * @param int         $index Offset of the opening quote.
	 *
	 * @throws SearchTermSyntaxException When the phrase is unterminated or empty.
	 *
	 * @return array{type: string, value: string, position: int, leading: bool, trailing: bool}
	 */
	private function readPhrase(TokenizeRun $run, int $index): array {
		$closing = self::closingQuote(run: $run, index: $index);

		$value = mb_substr($run->term, ($index + 1), ($closing - $index - 1));
		if (trim($value) === '') {
			throw new SearchTermSyntaxException(
				reason: 'Empty quoted phrase',
				position: ($index + 1),
				term: $run->term
			);
		}

		return $this->termToken(value: $value, position: ($index + 1));
	}//end readPhrase()

	/**
	 * The offset of the quote that closes the phrase opened at $index.
	 *
	 * @param TokenizeRun $run   The tokenize pass.
	 * @param int         $index Offset of the opening quote.
	 *
	 * @throws SearchTermSyntaxException When the phrase is unterminated.
	 *
	 * @return int The closing quote's offset.
	 */
	private static function closingQuote(TokenizeRun $run, int $index): int {
		$closing = mb_strpos($run->term, '"', ($index + 1));
		if ($closing === false) {
			throw new SearchTermSyntaxException(
				reason: 'Unterminated quoted phrase opened',
				position: ($index + 1),
				term: $run->term
			);
		}

		return $closing;
	}//end closingQuote()

	/**
	 * The offset just past the word starting at $index.
	 *
	 * @param TokenizeRun $run   The tokenize pass.
	 * @param int         $index Offset of the word's first character.
	 *
	 * @return int
	 */
	private function wordEnd(TokenizeRun $run, int $index): int {
		$end = $index;
		while ($end < $run->length) {
			$character = mb_substr($run->term, $end, 1);
			if (trim($character) === '' || in_array($character, self::WORD_BREAKS, true) === true) {
				break;
			}

			$end++;
		}

		return $end;
	}//end wordEnd()

	/**
	 * Read a bare word, which may be a keyword or a wildcarded term.
	 *
	 * @param TokenizeRun $run   The tokenize pass.
	 * @param int         $index Offset of the word's first character.
	 *
	 * @throws SearchTermSyntaxException When the word is a lone wildcard.
	 *
	 * @return array{type: string, value: string, position: int, leading: bool, trailing: bool}
	 */
	private function readWord(TokenizeRun $run, int $index): array {
		$raw = mb_substr($run->term, $index, ($this->wordEnd(run: $run, index: $index) - $index));
		$position = ($index + 1);

		if (in_array($raw, self::KEYWORDS, true) === true) {
			return $this->markerToken(marker: $raw, position: $position);
		}

		$value = trim($raw, '*');
		if ($value === '') {
			throw new SearchTermSyntaxException(reason: 'A wildcard needs a term beside it', position: $position, term: $run->term);
		}

		$token = $this->termToken(value: $value, position: $position);
		$token['leading'] = str_starts_with($raw, '*');
		$token['trailing'] = str_ends_with($raw, '*');

		return $token;
	}//end readWord()
}//end class
