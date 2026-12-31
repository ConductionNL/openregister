<?php

/**
 * OpenRegister PatternEscapes
 *
 * The escapes of an XPath regular expression, as PCRE.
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
 * Escapes of XPath (XQuery F&O 3.1, section 5.6) regular expressions as PCRE,
 * for PatternTranslator.
 *
 * `\d`, `\w` and `\s` are written out with their Unicode and XML meanings,
 * `\i` and `\c` as the XML name characters, and a category escape is kept
 * when PCRE knows the category. A Unicode block escape, a negated name class
 * inside a class and an escape XPath does not define are refused.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.5
 */
final class PatternEscapes {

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
	 * The members of each multi-character escape.
	 *
	 * @var array<string, string>
	 */
	private const CLASS_MEMBERS = [
		'd' => '\p{Nd}',
		'D' => '\P{Nd}',
		's' => self::SPACE,
		'S' => self::NON_SPACE,
		'w' => '\p{L}\p{M}\p{N}\p{S}',
		'W' => '\p{P}\p{Z}\p{C}',
		'i' => self::NAME_START,
		'c' => self::NAME_START.self::NAME_EXTRA,
	];

	/**
	 * The negated name escapes and the escape each one negates.
	 *
	 * @var array<string, string>
	 */
	private const NEGATED_ESCAPES = ['I' => 'i', 'C' => 'c'];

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
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function escape(array $chars, int $at, array $state): array {
		$next = ($chars[$at + 1] ?? '');
		if ($next === 'p' || $next === 'P') {
			return $this->categoryEscape(chars: $chars, at: $at, state: $state);
		}

		$backReference = $this->backReference(letter: $next, state: $state);
		if ($backReference !== null) {
			return [$backReference, ($at + 1)];
		}

		$class = $this->classEscape(letter: $next, state: $state);
		if ($class !== null) {
			return [$class, ($at + 1)];
		}

		return [$this->singleEscape(letter: $next, pattern: $state['pattern']), ($at + 1)];
	}//end escape()

	/**
	 * A back-reference `\1` to `\9`, which has no meaning inside a character class.
	 *
	 * @param string               $letter The character after the backslash.
	 * @param array<string, mixed> $state  The state.
	 *
	 * @return string|null The PCRE back-reference, or null when this is no back-reference.
	 */
	private function backReference(string $letter, array $state): ?string {
		if (preg_match('/^[1-9]$/', $letter) !== 1 || $state['inClass'] !== false) {
			return null;
		}

		return '\\g{'.$letter.'}';
	}//end backReference()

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
		if ($state['inClass'] === true) {
			return $this->classMember(letter: $letter, members: self::CLASS_MEMBERS, pattern: $state['pattern']);
		}

		if (isset(self::NEGATED_ESCAPES[$letter]) === true) {
			return '[^'.self::CLASS_MEMBERS[self::NEGATED_ESCAPES[$letter]].']';
		}

		if (isset(self::CLASS_MEMBERS[$letter]) === false) {
			return null;
		}

		return '['.self::CLASS_MEMBERS[$letter].']';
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
