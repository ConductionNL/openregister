<?php

/**
 * Keeps the backslash of an escape Twig does not know, inside template strings.
 *
 * Twig 3 drops the backslash of an unknown escape in a string literal (and
 * deprecates doing so), so the pattern of `code matches '/^\d+$/'` reaches
 * `preg_match` as `/^d+$/` and a mapping silently matches the wrong thing.
 * Twig 4 keeps the backslash. This rewrites `\d`, `\s`, `\.` and every other
 * unknown escape inside the string literals of `{{ }}` and `{% %}` blocks to
 * `\\d` and so on, which Twig 3 lexes to the intended `\d`: the Twig 4
 * behaviour. The escapes Twig knows (`\n`, `\t`, `\r`, `\f`, `\v`, `\\`,
 * quotes, `\#{`, `\x..` and octal digits) keep their meaning. Text outside
 * the blocks and comments is left alone, and no line breaks are added, so
 * error line numbers stay right.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Twig
 * @package  OCA\OpenRegister\Twig
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Twig;

/**
 * The template source rewrite.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingTemplateEscapes {

	/**
	 * The letters Twig turns into a control character.
	 */
	private const CONTROL_LETTERS = 'fnrtv';

	/**
	 * The source with every unknown escape inside a block's strings doubled.
	 *
	 * @param string $code The template source.
	 *
	 * @return string The rewritten source.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	public static function keepUnknown(string $code): string {
		if (str_contains($code, '\\') === false) {
			return $code;
		}

		$out   = '';
		$state = ['pos' => 0, 'close' => null, 'quote' => null];
		while ($state['pos'] < strlen($code)) {
			[$text, $state] = self::step(code: $code, state: $state);
			$out .= $text;
		}

		return $out;
	}//end keepUnknown()

	/**
	 * One step of the scan: plain text up to a tag, code up to a string or the tag's end, or a string.
	 *
	 * @param string                                        $code  The template source.
	 * @param array{pos:int,close:?string,quote:?string} $state Where the scan is: the position, the open tag's closer and the open string's quote.
	 *
	 * @return array{0:string,1:array{pos:int,close:?string,quote:?string}} The text to emit and the next state.
	 */
	private static function step(string $code, array $state): array {
		if ($state['close'] === null) {
			[$text, $state['pos'], $state['close']] = self::text(code: $code, pos: $state['pos'], pair: substr($code, $state['pos'], 2));
			return [$text, $state];
		}

		if ($state['quote'] === null) {
			[$text, $state['pos'], $state['close'], $state['quote']] = self::code(code: $code, pos: $state['pos'], close: $state['close']);
			return [$text, $state];
		}

		[$text, $state['pos'], $state['quote']] = self::inString(code: $code, pos: $state['pos'], quote: $state['quote']);
		return [$text, $state];
	}//end step()

	/**
	 * One step through template text: a block opening, a comment, or one character.
	 *
	 * @param string $code The template source.
	 * @param int    $pos  The position.
	 * @param string $pair The two characters at the position.
	 *
	 * @return array{0: string, 1: int, 2: string|null} The text, the next position and the closing of an opened block.
	 */
	private static function text(string $code, int $pos, string $pair): array {
		$closings = ['{{' => '}}', '{%' => '%}'];
		if (isset($closings[$pair]) === true) {
			return [$pair, $pos + 2, $closings[$pair]];
		}

		if ($pair === '{#') {
			return self::comment(code: $code, pos: $pos);
		}

		return [$code[$pos], $pos + 1, null];
	}//end text()

	/**
	 * A template comment from its opening up to and including its closing, or to the end when it never closes.
	 *
	 * @param string $code The template source.
	 * @param int    $pos  The position of the comment's opening.
	 *
	 * @return array{0: string, 1: int, 2: null} The comment, the next position and no opened block.
	 */
	private static function comment(string $code, int $pos): array {
		$end = strpos($code, '#}', $pos + 2);
		if ($end === false) {
			return [substr($code, $pos), strlen($code), null];
		}

		return [substr($code, $pos, $end + 2 - $pos), $end + 2, null];
	}//end comment()

	/**
	 * One step through block code: a string opening, the block closing, or one character.
	 *
	 * @param string $code  The template source.
	 * @param int    $pos   The position.
	 * @param string $close The closing of the open block.
	 *
	 * @return array{0: string, 1: int, 2: string|null, 3: string|null} The text, the next position, the block closing and the opened quote.
	 */
	private static function code(string $code, int $pos, string $close): array {
		$char = $code[$pos];
		if ($char === "'" || $char === '"') {
			return [$char, $pos + 1, $close, $char];
		}

		if (substr($code, $pos, 2) === $close) {
			return [$close, $pos + 2, null, null];
		}

		return [$char, $pos + 1, $close, null];
	}//end code()

	/**
	 * One step through a string literal: an escape, the closing quote, or one character.
	 *
	 * @param string $code  The template source.
	 * @param int    $pos   The position.
	 * @param string $quote The quote that opened the string.
	 *
	 * @return array{0: string, 1: int, 2: string|null} The text, the next position and the quote still open.
	 */
	private static function inString(string $code, int $pos, string $quote): array {
		$char = $code[$pos];
		if ($char === $quote) {
			return [$char, $pos + 1, null];
		}

		if ($char !== '\\') {
			return [$char, $pos + 1, $quote];
		}

		if (self::isKnownEscape(code: $code, pos: $pos + 1) === true) {
			return [substr($code, $pos, 2), $pos + 2, $quote];
		}

		return ['\\\\', $pos + 1, $quote];
	}//end inString()

	/**
	 * Whether the character after a backslash makes an escape Twig knows.
	 *
	 * @param string $code The template source.
	 * @param int    $pos  The position after the backslash.
	 *
	 * @return bool True for a known escape.
	 */
	private static function isKnownEscape(string $code, int $pos): bool {
		$next = ($code[$pos] ?? '');
		$then = ($code[$pos + 1] ?? '');
		if ($next === '' || str_contains(self::CONTROL_LETTERS . '\\\'"', $next) === true) {
			return true;
		}

		if ($next === '#') {
			return $then === '{';
		}

		return self::isNumericEscape(next: $next, then: $then);
	}//end isKnownEscape()

	/**
	 * Whether a backslash starts a hexadecimal (`\x4F`) or an octal (`\117`) escape.
	 *
	 * @param string $next The character after the backslash.
	 * @param string $then The character after that, or ''.
	 *
	 * @return bool True for a known numeric escape.
	 */
	private static function isNumericEscape(string $next, string $then): bool {
		if ($next === 'x') {
			return $then !== '' && ctype_xdigit($then) === true;
		}

		return ctype_digit($next) === true && $next < '8';
	}//end isNumericEscape()
}//end class
