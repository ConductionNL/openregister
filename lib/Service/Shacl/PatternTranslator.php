<?php

/**
 * OpenRegister PatternTranslator
 *
 * Translates the XPath regular expressions of `sh:pattern` and `sh:flags` to
 * PCRE.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * XPath (XQuery F&O 3.1, section 5.6) regular expression to PCRE.
 *
 * SHACL's `sh:pattern` follows `fn:matches`, which differs from PCRE in ways
 * that change what matches: `\d`, `\w` and `\s` have Unicode and XML meanings,
 * `.` stops at a carriage return too, `$` never matches before a final
 * newline, `\i` and `\c` are XML name characters, and the `x` flag does not
 * make `#` a comment. Each of those is written out explicitly. What PCRE
 * cannot express (character class subtraction, Unicode block escapes, a
 * negated name class inside a class) is refused with the reason, so the
 * attach step can report `shapes_unsupported_pattern`.
 *
 * The translator is a pure function of its arguments.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.5
 */
final class PatternTranslator {

	/**
	 * Translate a pattern and its flags to a complete PCRE with delimiters.
	 *
	 * @param string $pattern The `sh:pattern` value.
	 * @param string $flags   The `sh:flags` value, any of `s`, `m`, `i`, `x`, `q`.
	 *
	 * @return string A PCRE that preg_match() accepts.
	 *
	 * @throws UnsupportedPatternException When PCRE cannot express the pattern.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function translate(string $pattern, string $flags=''): string {
		if (preg_match('/^[smixq]*$/', $flags) !== 1) {
			throw new UnsupportedPatternException(pattern: $pattern, reason: 'the flags "'.$flags.'" are not XPath flags');
		}

		$body = preg_quote($pattern, '/');
		if (str_contains($flags, 'q') === false) {
			$body = $this->body(pattern: $pattern, flags: $flags);
		}

		$pcre = '/'.$body.'/'.$this->modifiers(flags: $flags);
		if ($this->compiles(pcre: $pcre) === false) {
			throw new UnsupportedPatternException(pattern: $pattern, reason: 'it is not a valid regular expression');
		}

		return $pcre;
	}//end translate()

	/**
	 * Whether PCRE compiles an expression; the compile warning is kept out of the log.
	 *
	 * @param string $pcre The expression with delimiters and modifiers.
	 *
	 * @return bool
	 */
	private function compiles(string $pcre): bool {
		set_error_handler(static fn (): bool => true);
		try {
			return preg_match($pcre, '') !== false;
		} finally {
			restore_error_handler();
		}
	}//end compiles()

	/**
	 * The PCRE modifiers for XPath flags.
	 *
	 * Always Unicode; `D` so `$` is the end of the input as in XPath. With `q`
	 * only `i` has an effect.
	 *
	 * @param string $flags The XPath flags.
	 *
	 * @return string
	 */
	private function modifiers(string $flags): string {
		$kept = 'smi';
		if (str_contains($flags, 'q') === true) {
			$kept = 'i';
		}

		$modifiers = 'uD';
		foreach (str_split($kept) as $flag) {
			if (str_contains($flags, $flag) === true) {
				$modifiers .= $flag;
			}
		}

		return $modifiers;
	}//end modifiers()

	/**
	 * Translate the pattern body, character by character.
	 *
	 * @param string $pattern The pattern.
	 * @param string $flags   The XPath flags.
	 *
	 * @return string The PCRE body without delimiters.
	 *
	 * @throws UnsupportedPatternException When PCRE cannot express the pattern.
	 */
	private function body(string $pattern, string $flags): string {
		$chars = mb_str_split($pattern);
		$state = ['pattern' => $pattern, 'dotAll' => str_contains($flags, 's'), 'extended' => str_contains($flags, 'x'), 'inClass' => false];
		$out   = '';
		$count = count($chars);
		for ($at = 0; $at < $count; $at++) {
			[$text, $at, $state] = $this->token(chars: $chars, at: $at, state: $state);
			$out .= $text;
		}

		if ($state['inClass'] === true) {
			throw new UnsupportedPatternException(pattern: $pattern, reason: 'a character class is not closed');
		}

		return $out;
	}//end body()

	/**
	 * Translate the token that starts at a position.
	 *
	 * @param array<int, string>   $chars The pattern's characters.
	 * @param int                  $at    The position.
	 * @param array<string, mixed> $state `pattern`, `dotAll`, `extended`, `inClass`.
	 *
	 * @return array{0: string, 1: int, 2: array<string, mixed>} The PCRE text, the last position read, the state.
	 *
	 * @throws UnsupportedPatternException When PCRE cannot express the token.
	 */
	private function token(array $chars, int $at, array $state): array {
		$char = $chars[$at];
		if ($char === '\\') {
			[$text, $at] = (new PatternEscapes())->escape(chars: $chars, at: $at, state: $state);
			return [$text, $at, $state];
		}

		if ($state['inClass'] === true) {
			return $this->classToken(chars: $chars, at: $at, state: $state);
		}

		return $this->plainToken(chars: $chars, at: $at, state: $state);
	}//end token()

	/**
	 * A token inside a character class.
	 *
	 * @param array<int, string>   $chars The pattern's characters.
	 * @param int                  $at    The position.
	 * @param array<string, mixed> $state The state.
	 *
	 * @return array{0: string, 1: int, 2: array<string, mixed>}
	 *
	 * @throws UnsupportedPatternException On character class subtraction.
	 */
	private function classToken(array $chars, int $at, array $state): array {
		$char = $chars[$at];
		if ($this->startsSubtraction(chars: $chars, at: $at) === true) {
			throw new UnsupportedPatternException(pattern: $state['pattern'], reason: 'character class subtraction has no PCRE form');
		}

		if ($char === ']') {
			$state['inClass'] = false;
			return [']', $at, $state];
		}

		if ($char === '[' || $char === '/') {
			return ['\\'.$char, $at, $state];
		}

		return [$char, $at, $state];
	}//end classToken()

	/**
	 * A token outside a character class.
	 *
	 * @param array<int, string>   $chars The pattern's characters.
	 * @param int                  $at    The position.
	 * @param array<string, mixed> $state The state.
	 *
	 * @return array{0: string, 1: int, 2: array<string, mixed>}
	 *
	 * @throws UnsupportedPatternException On a group construct XPath does not have.
	 */
	private function plainToken(array $chars, int $at, array $state): array {
		$char = $chars[$at];
		if ($state['extended'] === true && $this->isWhitespace(char: $char) === true) {
			return ['', $at, $state];
		}

		if ($this->opensUnsupportedGroup(chars: $chars, at: $at) === true) {
			throw new UnsupportedPatternException(pattern: $state['pattern'], reason: 'XPath has no "(?" group other than "(?:"');
		}

		if ($char === '[') {
			$state['inClass'] = true;
			return [$this->classOpening(chars: $chars, at: $at), $this->classOpeningEnd(chars: $chars, at: $at), $state];
		}

		return [$this->plainChar(char: $char, dotAll: $state['dotAll']), $at, $state];
	}//end plainToken()

	/**
	 * Whether a class subtraction (`-[`) starts at the position.
	 *
	 * @param array<int, string> $chars The pattern's characters.
	 * @param int                $at    The position.
	 *
	 * @return bool True for a subtraction.
	 */
	private function startsSubtraction(array $chars, int $at): bool {
		return $chars[$at] === '-' && ($chars[$at + 1] ?? '') === '[';
	}//end startsSubtraction()

	/**
	 * Whether a character is whitespace the `x` flag ignores.
	 *
	 * @param string $char The character.
	 *
	 * @return bool True for whitespace.
	 */
	private function isWhitespace(string $char): bool {
		return in_array($char, [' ', "\t", "\n", "\r"], true);
	}//end isWhitespace()

	/**
	 * Whether a `(?` group other than `(?:` opens at the position.
	 *
	 * @param array<int, string> $chars The pattern's characters.
	 * @param int                $at    The position.
	 *
	 * @return bool True for a group XPath does not have.
	 */
	private function opensUnsupportedGroup(array $chars, int $at): bool {
		return $chars[$at] === '(' && ($chars[$at + 1] ?? '') === '?' && ($chars[$at + 2] ?? '') !== ':';
	}//end opensUnsupportedGroup()

	/**
	 * The opening of a class: `[`, or `[^` for a negated class.
	 *
	 * @param array<int, string> $chars The pattern's characters.
	 * @param int                $at    The position of `[`.
	 *
	 * @return string
	 */
	private function classOpening(array $chars, int $at): string {
		$negated = (($chars[$at + 1] ?? '') === '^');
		if ($negated === true) {
			return '[^';
		}

		return '[';
	}//end classOpening()

	/**
	 * The last position the class opening covers.
	 *
	 * @param array<int, string> $chars The pattern's characters.
	 * @param int                $at    The position of `[`.
	 *
	 * @return int
	 */
	private function classOpeningEnd(array $chars, int $at): int {
		if (($chars[$at + 1] ?? '') === '^') {
			return ($at + 1);
		}

		return $at;
	}//end classOpeningEnd()

	/**
	 * A plain character outside a class.
	 *
	 * @param string $char   The character.
	 * @param bool   $dotAll Whether the `s` flag is set.
	 *
	 * @return string
	 */
	private function plainChar(string $char, bool $dotAll): string {
		if ($char === '.' && $dotAll === false) {
			// XPath's dot also stops at a carriage return; PCRE's only at a newline.
			return '[^\n\r]';
		}

		if ($char === '/') {
			return '\\/';
		}

		return $char;
	}//end plainChar()
}//end class
