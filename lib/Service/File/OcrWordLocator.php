<?php

/**
 * Finds where a detected text value sits among OCR words.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * Matches a value's tokens against consecutive words on one page and answers
 * the box that covers every matched word, once per occurrence, in reading order.
 *
 * Tokens are compared case-insensitively with punctuation at their edges
 * dropped, so "Jansen," in the OCR matches the entity value "Jansen".
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
class OcrWordLocator {

	/**
	 * Every occurrence of a value among the words.
	 *
	 * @param string                                                                                  $value The value.
	 * @param list<array{text: string, page: int|null, box: array{x: float, y: float, w: float, h: float}}> $words The OCR words.
	 *
	 * @return list<array{page: int|null, box: array{x: float, y: float, w: float, h: float}}> The occurrences.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function locate(string $value, array $words): array {
		$tokens = $this->tokens(text: $value);
		if ($tokens === []) {
			return [];
		}

		return $this->occurrences(tokens: $tokens, words: $words);
	}//end locate()

	/**
	 * Every run of consecutive words that matches the tokens, scanned left to right.
	 *
	 * @param list<string>                                                                                  $tokens The value's tokens, not empty.
	 * @param list<array{text: string, page: int|null, box: array{x: float, y: float, w: float, h: float}}> $words  The OCR words.
	 *
	 * @return list<array{page: int|null, box: array{x: float, y: float, w: float, h: float}}> The occurrences.
	 */
	private function occurrences(array $tokens, array $words): array {
		$normalised = $this->normalised(words: $words);
		$found      = [];
		$count      = count($words);
		for ($index = 0; $index < $count; $index++) {
			$end = $this->matchAt(tokens: $tokens, normalised: $normalised, words: $words, start: $index);
			if ($end !== null) {
				$found[] = $this->occurrence(words: array_slice($words, $index, ($end - $index + 1)));
				// The scan resumes after the match's last word.
				$index = $end;
			}
		}

		return $found;
	}//end occurrences()

	/**
	 * Each word's text, normalised to its tokens joined by single spaces.
	 *
	 * @param list<array{text: string}> $words The OCR words.
	 *
	 * @return list<string> The normalised words, in the same order.
	 */
	private function normalised(array $words): array {
		$normalised = [];
		foreach ($words as $word) {
			$normalised[] = implode(' ', $this->tokens(text: $word['text']));
		}

		return $normalised;
	}//end normalised()

	/**
	 * One occurrence: the first matched word's page and the box covering all of them.
	 *
	 * @param non-empty-list<array{page: int|null, box: array{x: float, y: float, w: float, h: float}}> $words The matched words.
	 *
	 * @return array{page: int|null, box: array{x: float, y: float, w: float, h: float}} The occurrence.
	 */
	private function occurrence(array $words): array {
		return [
			'page' => $words[0]['page'],
			'box'  => $this->union(words: $words),
		];
	}//end occurrence()

	/**
	 * The index of the last word of a match starting at $start, or null.
	 *
	 * @param list<string>                     $tokens     The value's tokens.
	 * @param list<string>                     $normalised The words, normalised.
	 * @param list<array{page: int|null}>      $words      The words, for their page.
	 * @param int                              $start      Where to start.
	 *
	 * @return int|null The last word's index.
	 */
	private function matchAt(array $tokens, array $normalised, array $words, int $start): ?int {
		$wanted = $tokens;
		$index = $start;
		while ($wanted !== []) {
			if (self::stopsAt(index: $index, start: $start, normalised: $normalised, words: $words) === true) {
				return null;
			}

			$wanted = self::afterWord(wanted: $wanted, word: $normalised[$index]);
			if ($wanted === null) {
				return null;
			}

			$index++;
		}

		return ($index - 1);
	}//end matchAt()

	/**
	 * Whether a match from $start cannot go on at $index: past the last word, on another page, or
	 * starting on a word that is only punctuation.
	 *
	 * @param int                         $index      The word to read next.
	 * @param int                         $start      Where the match started.
	 * @param list<string>                $normalised The words, normalised.
	 * @param list<array{page: int|null}> $words      The words, for their page.
	 *
	 * @return bool True when the match stops.
	 */
	private static function stopsAt(int $index, int $start, array $normalised, array $words): bool {
		return $index >= count($normalised)
			|| $words[$index]['page'] !== $words[$start]['page']
			|| ($normalised[$index] === '' && $index === $start);
	}//end stopsAt()

	/**
	 * The tokens still wanted after one word, or null when the word does not continue them.
	 *
	 * A word that is only punctuation sits between tokens without breaking the match.
	 *
	 * @param list<string> $wanted The tokens still wanted.
	 * @param string       $word   The normalised word.
	 *
	 * @return list<string>|null The tokens left, or null.
	 */
	private static function afterWord(array $wanted, string $word): ?array {
		if ($word === '') {
			return $wanted;
		}

		$wordTokens = explode(' ', $word);
		if (array_slice($wanted, 0, count($wordTokens)) !== $wordTokens) {
			return null;
		}

		return array_slice($wanted, count($wordTokens));
	}//end afterWord()

	/**
	 * Lower-cased tokens with their edge punctuation dropped.
	 *
	 * @param string $text The text.
	 *
	 * @return list<string> The tokens.
	 */
	private function tokens(string $text): array {
		$out = [];
		foreach (preg_split('/\s+/u', mb_strtolower(trim($text))) as $token) {
			$token = preg_replace('/^[\p{P}\p{S}]+|[\p{P}\p{S}]+$/u', '', $token);
			if ($token !== null && $token !== '') {
				$out[] = $token;
			}
		}

		return $out;
	}//end tokens()

	/**
	 * The box that covers every given word.
	 *
	 * @param list<array{box: array{x: float, y: float, w: float, h: float}}> $words The words.
	 *
	 * @return array{x: float, y: float, w: float, h: float} The box.
	 */
	private function union(array $words): array {
		$left = 1.0;
		$top = 1.0;
		$right = 0.0;
		$bottom = 0.0;
		foreach ($words as $word) {
			$box = $word['box'];
			$left = min($left, $box['x']);
			$top = min($top, $box['y']);
			$right = max($right, ($box['x'] + $box['w']));
			$bottom = max($bottom, ($box['y'] + $box['h']));
		}

		return ['x' => $left, 'y' => $top, 'w' => ($right - $left), 'h' => ($bottom - $top)];
	}//end union()
}//end class
