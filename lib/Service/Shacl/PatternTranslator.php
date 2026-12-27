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
	 * XML 1.0 NameStartChar, as the members of a PCRE character class.
	 */
	private const NAME_START = ':A-Z_a-z\x{C0}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{2FF}\x{370}-\x{37D}\x{37F}-\x{1FFF}'
		.'\x{200C}-\x{200D}\x{2070}-\x{218F}\x{2C00}-\x{2FEF}\x{3001}-\x{D7FF}\x{F900}-\x{FDCF}\x{FDF0}-\x{FFFD}'
		.'\x{10000}-\x{EFFFF}';

	/**
	 * XML 1.0 NameChar beyond NameStartChar.
	 */
	private const NAME_EXTRA = '\-.0-9\x{B7}\x{300}-\x{36F}\x{203F}-\x{2040}';

	/**
	 * XPath whitespace for `\s`: space, tab, newline, carriage return.
	 */
	private const SPACE = '\x20\t\n\r';

	/**
	 * Every character except the four of SPACE.
	 */
	private const NON_SPACE = '\x00-\x08\x0B\x0C\x0E-\x1F\x21-\x{10FFFF}';

	/**
	 * Characters a backslash may escape on its own (XSD SingleCharEsc).
	 */
	private const SINGLE_ESCAPES = '\\|.-^?*+{}()[]$';

	/**
	 * Translate a pattern and its flags to a complete PCRE with delimiters.
	 *
	 * @param string $pattern The `sh:pattern` value.
	 * @param string $flags   The `sh:flags` value, any of `s`, `m`, `i`, `x`, `q`.
	 *
	 * @return string A PCRE that preg_match() accepts.
	 *
	 * @throws UnsupportedPatternException When PCRE cannot express the pattern.
	 */
	public function translate(string $pattern, string $flags=''): string {
		if (preg_match('/^[smixq]*$/', $flags) !== 1) {
			throw new UnsupportedPatternException(pattern: $pattern, reason: 'the flags "'.$flags.'" are not XPath flags');
		}

		if (str_contains($flags, 'q') === true) {
			$body = preg_quote($pattern, '/');
		} else {
			$body = $this->body(pattern: $pattern, flags: $flags);
		}

		$pcre = '/'.$body.'/'.$this->modifiers(flags: $flags);
		if (@preg_match($pcre, '') === false) {
			throw new UnsupportedPatternException(pattern: $pattern, reason: 'it is not a valid regular expression');
		}

		return $pcre;
	}//end translate()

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
			[$text, $at] = $this->escape(chars: $chars, at: $at, state: $state);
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
		if ($char === '-' && ($chars[$at + 1] ?? '') === '[') {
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
		if ($state['extended'] === true && in_array($char, [' ', "\t", "\n", "\r"], true) === true) {
			return ['', $at, $state];
		}

		if ($char === '(' && ($chars[$at + 1] ?? '') === '?' && ($chars[$at + 2] ?? '') !== ':') {
			throw new UnsupportedPatternException(pattern: $state['pattern'], reason: 'XPath has no "(?" group other than "(?:"');
		}

		if ($char === '[') {
			$state['inClass'] = true;
			return [$this->classOpening(chars: $chars, at: $at), $this->classOpeningEnd(chars: $chars, at: $at), $state];
		}

		return [$this->plainChar(char: $char, dotAll: $state['dotAll']), $at, $state];
	}//end plainToken()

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

	/**
	 * An escape: `\` and what follows.
	 *
	 * @param array<int, string>   $chars The pattern's characters.
	 * @param int                  $at    The position of the backslash.
	 * @param array<string, mixed> $state The state.
	 *
	 * @return array{0: string, 1: int} The PCRE text and the last position read.
	 *
	 * @throws UnsupportedPatternException When the escape has no PCRE form.
	 */
	private function escape(array $chars, int $at, array $state): array {
		$next = ($chars[$at + 1] ?? '');
		if ($next === 'p' || $next === 'P') {
			return $this->categoryEscape(chars: $chars, at: $at, state: $state);
		}

		if (preg_match('/^[1-9]$/', $next) === 1 && $state['inClass'] === false) {
			return ['\\g{'.$next.'}', ($at + 1)];
		}

		$class = $this->classEscape(letter: $next, state: $state);
		if ($class !== null) {
			return [$class, ($at + 1)];
		}

		return [$this->singleEscape(letter: $next, pattern: $state['pattern']), ($at + 1)];
	}//end escape()

	/**
	 * A single-character escape: `\n`, `\r`, `\t` and the escaped metacharacters.
	 *
	 * @param string $letter  The character after the backslash.
	 * @param string $pattern The pattern, for the refusal.
	 *
	 * @return string
	 *
	 * @throws UnsupportedPatternException On an escape XPath does not define.
	 */
	private function singleEscape(string $letter, string $pattern): string {
		if (in_array($letter, ['n', 'r', 't'], true) === true) {
			return '\\'.$letter;
		}

		if ($letter !== '' && str_contains(self::SINGLE_ESCAPES, $letter) === true) {
			return '\\'.$letter;
		}

		throw new UnsupportedPatternException(pattern: $pattern, reason: 'XPath has no escape "\\'.$letter.'"');
	}//end singleEscape()

	/**
	 * A multi-character escape (`\d`, `\s`, `\w`, `\i`, `\c` and their negations).
	 *
	 * @param string               $letter The character after the backslash.
	 * @param array<string, mixed> $state  The state.
	 *
	 * @return string|null The PCRE text, or null when the letter is not one of them.
	 *
	 * @throws UnsupportedPatternException On a negated name class inside a class.
	 */
	private function classEscape(string $letter, array $state): ?string {
		$members = [
			'd' => '\p{Nd}',
			'D' => '\P{Nd}',
			's' => self::SPACE,
			'S' => self::NON_SPACE,
			'w' => '\p{L}\p{M}\p{N}\p{S}',
			'W' => '\p{P}\p{Z}\p{C}',
			'i' => self::NAME_START,
			'c' => self::NAME_START.self::NAME_EXTRA,
		];
		if ($state['inClass'] === true) {
			return $this->classMember(letter: $letter, members: $members, pattern: $state['pattern']);
		}

		$negated = ['I' => 'i', 'C' => 'c'];
		if (isset($negated[$letter]) === true) {
			return '[^'.$members[$negated[$letter]].']';
		}

		if (isset($members[$letter]) === false) {
			return null;
		}

		return '['.$members[$letter].']';
	}//end classEscape()

	/**
	 * A multi-character escape inside a class, as class members.
	 *
	 * @param string                $letter  The character after the backslash.
	 * @param array<string, string> $members The members of each escape.
	 * @param string                $pattern The pattern, for the refusal.
	 *
	 * @return string|null
	 *
	 * @throws UnsupportedPatternException On `\I` or `\C`, which have no member form.
	 */
	private function classMember(string $letter, array $members, string $pattern): ?string {
		if ($letter === 'I' || $letter === 'C') {
			throw new UnsupportedPatternException(pattern: $pattern, reason: '"\\'.$letter.'" inside a character class has no PCRE form');
		}

		return ($members[$letter] ?? null);
	}//end classMember()

	/**
	 * A category escape `\p{..}` or `\P{..}`.
	 *
	 * @param array<int, string>   $chars The pattern's characters.
	 * @param int                  $at    The position of the backslash.
	 * @param array<string, mixed> $state The state.
	 *
	 * @return array{0: string, 1: int}
	 *
	 * @throws UnsupportedPatternException On a block escape or a malformed category.
	 */
	private function categoryEscape(array $chars, int $at, array $state): array {
		$rest = implode('', array_slice($chars, ($at + 2)));
		if (preg_match('/^\{([A-Za-z0-9-]+)\}/', $rest, $match) !== 1) {
			throw new UnsupportedPatternException(pattern: $state['pattern'], reason: 'a "\\p" escape needs a category in braces');
		}

		$name = $match[1];
		if (str_starts_with($name, 'Is') === true) {
			throw new UnsupportedPatternException(pattern: $state['pattern'], reason: 'the Unicode block escape "'.$name.'" has no PCRE form');
		}

		if (preg_match('/^(?:[LMNPSZC][a-z]?)$/', $name) !== 1) {
			throw new UnsupportedPatternException(pattern: $state['pattern'], reason: 'XPath has no category "'.$name.'"');
		}

		return ['\\'.$chars[$at + 1].'{'.$name.'}', ($at + 2 + mb_strlen($match[0]) - 1)];
	}//end categoryEscape()
}//end class
