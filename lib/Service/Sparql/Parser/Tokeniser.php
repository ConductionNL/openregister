<?php

/**
 * OpenRegister Tokeniser.
 *
 * Cuts SPARQL 1.1 query and update text into tokens with their line and column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * The SPARQL 1.1 lexer: every terminal of the grammar's lexical part, comments and
 * whitespace dropped, each token placed at its line and column.
 *
 * Terminals are tried in a fixed order, first match wins: an IRI before `<`, a
 * prefixed name before a keyword, a double before a decimal before an integer.
 * The parser combines a string with a following language tag or `^^` datatype.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
 */
final class Tokeniser {
	private const ECHAR_LETTERS = 'tbnrf"\'\\';
	private const ECHAR_VALUES  = "\t\x08\n\r\f\"'\\";
	private const PN_LOCAL_CHAR = '(?:[\p{L}\p{N}_:]|%[0-9A-Fa-f]{2}|\\\\[_~.\-!$&\'()*+,;=\/?#@%])';
	private const PN_LOCAL_MID  = '(?:[\p{L}\p{N}_.:\-]|%[0-9A-Fa-f]{2}|\\\\[_~.\-!$&\'()*+,;=\/?#@%])';
	private const PN_PREFIX     = '(?:\p{L}(?:[\p{L}\p{N}_.\-]*[\p{L}\p{N}_\-])?)?';
	private const PN_LOCAL      = '(?:'.self::PN_LOCAL_CHAR.'(?:'.self::PN_LOCAL_MID.'*'.self::PN_LOCAL_CHAR.')?)?';

	/**
	 * Terminal patterns in the order they are tried; a null type is skipped text.
	 *
	 * @var list<array{0: TokenType|null, 1: string}>
	 */
	private readonly array $terminals;

	/**
	 * Build the terminal table.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
	 */
	public function __construct() {
		$this->terminals = [
			[null, '\s+'],
			[null, '#[^\n\r]*'],
			[TokenType::IRI, '<([^<>"{}|^`\\\\\x00-\x20]*)>'],
			[TokenType::STRING, "'''((?:(?:'|'')?(?:[^'\\\\]|\\\\.))*)'''"],
			[TokenType::STRING, '"""((?:(?:"|"")?(?:[^"\\\\]|\\\\.))*)"""'],
			[TokenType::STRING, "'((?:[^'\\\\\\n\\r]|\\\\.)*)'"],
			[TokenType::STRING, '"((?:[^"\\\\\n\r]|\\\\.)*)"'],
			[TokenType::LANGTAG, '@([a-zA-Z]+(?:-[a-zA-Z0-9]+)*)'],
			[TokenType::VARIABLE, '[?$]([\p{L}\p{N}_\x{00B7}\x{0300}-\x{036F}\x{203F}-\x{2040}]+)(?!:)'],
			[TokenType::BNODE, '_:([\p{L}\p{N}_](?:[\p{L}\p{N}_.\-]*[\p{L}\p{N}_\-])?)'],
			[TokenType::DOUBLE, '(\d+\.\d*[eE][+-]?\d+|\.\d+[eE][+-]?\d+|\d+[eE][+-]?\d+)'],
			[TokenType::DECIMAL, '(\d*\.\d+)'],
			[TokenType::INTEGER, '(\d+)'],
			[TokenType::PNAME, '('.self::PN_PREFIX.':'.self::PN_LOCAL.')'],
			[TokenType::KEYWORD, '([A-Za-z][A-Za-z_]*)'],
			[TokenType::PUNCT, '(\^\^|&&|\|\||!=|<=|>=|[{}()\[\];,.*+\-\/!=<>?|^])'],
		];
	}//end __construct()

	/**
	 * The tokens of the text, ending with one EOF token.
	 *
	 * @param string $text The SPARQL query or update text.
	 *
	 * @return list<Token>
	 *
	 * @throws SparqlSyntaxException When a character starts no terminal.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.1
	 */
	public function tokenise(string $text): array {
		$tokens   = [];
		$position = ['offset' => 0, 'line' => 1, 'column' => 1];
		while ($position['offset'] < strlen($text)) {
			[$type, $spelling, $value] = $this->match(text: $text, position: $position);
			self::refuseSurrogate(value: $value, position: $position);
			if ($type !== null) {
				$tokens[] = new Token(type: $type, value: $this->meaning(type: $type, value: $value), line: $position['line'], column: $position['column']);
			}

			$position = self::advance(position: $position, spelling: $spelling);
		}

		$tokens[] = new Token(type: TokenType::EOF, value: '', line: $position['line'], column: $position['column']);
		return $tokens;
	}//end tokenise()

	/**
	 * The first terminal that matches at the position: its type, its spelling and its captured value.
	 *
	 * @param string                                        $text     The whole text.
	 * @param array{offset: int, line: int, column: int}    $position Where to match.
	 *
	 * @return array{0: TokenType|null, 1: string, 2: string}
	 *
	 * @throws SparqlSyntaxException When no terminal matches.
	 */
	private function match(string $text, array $position): array {
		foreach ($this->terminals as [$type, $pattern]) {
			if (preg_match('/\G'.$pattern.'/u', $text, $found, 0, $position['offset']) === 1) {
				return [$type, $found[0], ($found[1] ?? $found[0])];
			}
		}

		$character = mb_substr(substr($text, $position['offset']), 0, 1);
		throw new SparqlSyntaxException(
			problem: sprintf("Unexpected character '%s'", $character),
			sparqlLine: $position['line'],
			sparqlColumn: $position['column']
		);
	}//end match()

	/**
	 * Refuse a `\u` escape of a surrogate code point, which is no character.
	 *
	 * @param string                                     $value    The captured text.
	 * @param array{offset: int, line: int, column: int} $position Where it starts.
	 *
	 * @return void
	 *
	 * @throws SparqlSyntaxException When the text escapes a surrogate.
	 */
	private static function refuseSurrogate(string $value, array $position): void {
		if (preg_match('/\\\\u[dD][89a-fA-F][0-9a-fA-F]{2}/', $value) === 1) {
			throw new SparqlSyntaxException(
				problem: 'A string escapes a surrogate code point',
				sparqlLine: $position['line'],
				sparqlColumn: $position['column']
			);
		}
	}//end refuseSurrogate()

	/**
	 * A token's meaning from its captured text: strings unescaped, keywords in upper case except `a`.
	 *
	 * @param TokenType $type  The terminal kind.
	 * @param string    $value The captured text.
	 *
	 * @return string
	 */
	private function meaning(TokenType $type, string $value): string {
		return match ($type) {
			TokenType::STRING => self::unescape(value: $value),
			TokenType::KEYWORD => self::keyword(word: $value),
			default => $value,
		};
	}//end meaning()

	/**
	 * A keyword in upper case; `a` (rdf:type) is case-sensitive and stays as it is.
	 *
	 * @param string $word The keyword as written.
	 *
	 * @return string
	 */
	private static function keyword(string $word): string {
		if ($word === 'a') {
			return 'a';
		}

		return strtoupper($word);
	}//end keyword()

	/**
	 * A string's value with its escapes (ECHAR, \u and \U) resolved.
	 *
	 * @param string $value The string's text between its quotes.
	 *
	 * @return string
	 */
	private static function unescape(string $value): string {
		return (string) preg_replace_callback(
			'/\\\\(?:u([0-9A-Fa-f]{4})|U([0-9A-Fa-f]{8})|(.))/u',
			fn (array $match): string => self::escaped(match: $match),
			$value
		);
	}//end unescape()

	/**
	 * The character one escape stands for: a code point for `\u` and `\U`, else an ECHAR.
	 *
	 * @param array<int,string> $match The escape and its captured groups.
	 *
	 * @return string
	 */
	private static function escaped(array $match): string {
		$echar = ($match[3] ?? '');
		if ($echar === '') {
			return (string) mb_chr((int) hexdec(($match[1] ?? '').($match[2] ?? '')), 'UTF-8');
		}

		$index = strpos(self::ECHAR_LETTERS, $echar);
		if ($index === false) {
			return $match[0];
		}

		return substr(self::ECHAR_VALUES, $index, 1);
	}//end escaped()

	/**
	 * The position after the spelling: lines counted, the column in characters.
	 *
	 * @param array{offset: int, line: int, column: int} $position The position before.
	 * @param string                                     $spelling The text consumed.
	 *
	 * @return array{offset: int, line: int, column: int}
	 */
	private static function advance(array $position, string $spelling): array {
		$lines = preg_split('/\r\n|\r|\n/', $spelling);
		$last  = (string) end($lines);
		$count = count($lines) - 1;

		$column = (mb_strlen($last) + 1);
		if ($count === 0) {
			$column = ($position['column'] + mb_strlen($last));
		}

		return ['offset' => ($position['offset'] + strlen($spelling)), 'line' => ($position['line'] + $count), 'column' => $column];
	}//end advance()
}//end class
