<?php

/**
 * ODataFilterParser — the parser of an OData `$filter`.
 *
 * Splits a filter into tokens and reads the comparisons it joins with `and`,
 * brackets allowed: `<property> <operator> <literal>`, where a literal is a
 * quoted string (`''` is one quote), a date, a number, `true` or `false`.
 * Everything else is refused with a message that names it: `or`, `not`,
 * functions, `null`, an unknown operator, an unquoted word, a trailing token.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use InvalidArgumentException;

/**
 * Reads the comparisons of an OData `$filter`.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataFilterParser {
	/**
	 * OData comparison operators and the OpenRegister operator each becomes; `eq` is a plain value.
	 *
	 * @var array<string, string|null>
	 */
	public const OPERATORS = [
		'eq' => null,
		'ne' => 'ne',
		'gt' => 'gt',
		'ge' => 'gte',
		'lt' => 'lt',
		'le' => 'lte',
	];


	/**
	 * The token patterns by type, tried in order where no punctuation or quote starts a token.
	 *
	 * @var array<string, string>
	 */
	private const TOKEN_PATTERNS = [
		'space' => '/\G\s+/',
		'date' => '/\G\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})?)?/',
		'number' => '/\G-?\d+(?:\.\d+)?/',
		'name' => '/\G[A-Za-z_][A-Za-z0-9_]*/',
	];


	/**
	 * The tokens of the filter being parsed.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $tokens = [];


	/**
	 * The position of the next token.
	 *
	 * @var int
	 */
	private int $pos = 0;


	/**
	 * The comparisons a non-empty filter joins, refusing anything left after them.
	 *
	 * @param string $filter The filter.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 *
	 * @throws InvalidArgumentException When the filter is malformed or uses what is not supported.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function comparisons(string $filter): array {
		$this->tokens = self::tokenize(filter: $filter);
		$this->pos = 0;
		$comparisons = $this->conjunction();
		if ($this->pos < count($this->tokens)) {
			throw new InvalidArgumentException('$filter: unexpected "'.$this->tokens[$this->pos][1].'"');
		}

		return $comparisons;
	}//end comparisons()

	/**
	 * Comparisons joined by `and`.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 */
	private function conjunction(): array {
		$comparisons = $this->operand();
		while ($this->peekWord(word: 'and') === true) {
			$this->pos++;
			$comparisons = array_merge($comparisons, $this->operand());
		}

		if ($this->peekWord(word: 'or') === true) {
			throw new InvalidArgumentException('$filter: "or" is not supported; send one request per alternative');
		}

		return $comparisons;
	}//end conjunction()

	/**
	 * A bracketed conjunction or one comparison.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 */
	private function operand(): array {
		$token = $this->next(expected: 'a comparison');
		if ($token[0] === '(') {
			return $this->bracketed();
		}

		return [$this->comparison(token: $token)];
	}//end operand()

	/**
	 * The conjunction inside an opened bracket, through its closing bracket.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 */
	private function bracketed(): array {
		$inner = $this->conjunction();
		if ($this->next(expected: '")"')[0] !== ')') {
			throw new InvalidArgumentException('$filter: missing ")"');
		}

		return $inner;
	}//end bracketed()

	/**
	 * One comparison, starting at the property name already read.
	 *
	 * @param array{0: string, 1: string} $token The token read.
	 *
	 * @return array{0: string, 1: string, 2: string|int|float|bool}
	 */
	private function comparison(array $token): array {
		if ($token[0] !== 'name') {
			throw new InvalidArgumentException('$filter: expected a property name, got "'.$token[1].'"');
		}

		$name = $token[1];
		if (in_array(strtolower($name), ['not', 'or', 'and'], true) === true) {
			throw new InvalidArgumentException('$filter: "'.strtolower($name).'" is not supported here');
		}

		return [$name, $this->operatorAfter(name: $name), $this->literal()];
	}//end comparison()

	/**
	 * The comparison operator after a property name.
	 *
	 * @param string $name The property name, for the message.
	 *
	 * @return string The operator, lower case.
	 */
	private function operatorAfter(string $name): string {
		if (($this->tokens[$this->pos][0] ?? '') === '(') {
			throw new InvalidArgumentException('$filter: the function '.$name.'() is not supported');
		}

		$operator = strtolower($this->next(expected: 'an operator')[1]);
		if (array_key_exists($operator, self::OPERATORS) === false) {
			throw new InvalidArgumentException('$filter: "'.$operator.'" is not one of '.implode(', ', array_keys(self::OPERATORS)));
		}

		return $operator;
	}//end operatorAfter()

	/**
	 * The value of a comparison.
	 *
	 * @return string|int|float|bool
	 */
	private function literal(): string|int|float|bool {
		[$type, $text] = $this->next(expected: 'a value');
		if ($type === 'string' || $type === 'date') {
			return $text;
		}

		if ($type === 'number') {
			return self::number(text: $text);
		}

		return self::word(type: $type, text: $text);
	}//end literal()

	/**
	 * A number token's value: an int when whole, else a float.
	 *
	 * @param string $text The number.
	 *
	 * @return int|float
	 */
	private static function number(string $text): int|float {
		if (preg_match('/^-?\d+$/', $text) === 1) {
			return (int)$text;
		}

		return (float)$text;
	}//end number()

	/**
	 * A value given as a bare word: `true` or `false`, anything else refused.
	 *
	 * @param string $type The token type.
	 * @param string $text The token text.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException For null, and for any other word or token.
	 */
	private static function word(string $type, string $text): bool {
		$word = strtolower($text);
		if ($type === 'name' && in_array($word, ['true', 'false'], true) === true) {
			return $word === 'true';
		}

		if ($type === 'name' && $word === 'null') {
			throw new InvalidArgumentException('$filter: comparing with null is not supported');
		}

		throw new InvalidArgumentException('$filter: "'.$text.'" is not a value; quote a text value as \'...\'');
	}//end word()

	/**
	 * The next token, refusing the end of the filter.
	 *
	 * @param string $expected What was expected, for the message.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function next(string $expected): array {
		$token = ($this->tokens[$this->pos] ?? null);
		if ($token === null) {
			throw new InvalidArgumentException('$filter: ended where '.$expected.' was expected');
		}

		$this->pos++;

		return $token;
	}//end next()

	/**
	 * Whether the next token is this word.
	 *
	 * @param string $word The word, lower case.
	 *
	 * @return bool
	 */
	private function peekWord(string $word): bool {
		$token = ($this->tokens[$this->pos] ?? null);

		return $token !== null && $token[0] === 'name' && strtolower($token[1]) === $word;
	}//end peekWord()

	/**
	 * Split a filter into tokens.
	 *
	 * @param string $filter The filter.
	 *
	 * @return list<array{0: string, 1: string}> Each a type (`name`, `string`, `number`, `date`, `(`, `)` or `,`) and its text.
	 *
	 * @throws InvalidArgumentException On a character no token starts with, or an unclosed string.
	 */
	private static function tokenize(string $filter): array {
		$tokens = [];
		$pos = 0;
		$length = strlen($filter);
		while ($pos < $length) {
			[$token, $pos] = self::tokenAt(filter: $filter, pos: $pos);
			if ($token[0] !== 'space') {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}//end tokenize()

	/**
	 * The token at a position, and the position after it.
	 *
	 * @param string $filter The filter.
	 * @param int    $pos    The position.
	 *
	 * @return array{0: array{0: string, 1: string}, 1: int} The token (type and text) and the next position.
	 *
	 * @throws InvalidArgumentException On a character no token starts with, or an unclosed string.
	 */
	private static function tokenAt(string $filter, int $pos): array {
		$char = $filter[$pos];
		if (in_array($char, ['(', ')', ','], true) === true) {
			return [[$char, $char], ($pos + 1)];
		}

		if ($char === "'") {
			[$text, $next] = self::quoted(filter: $filter, start: $pos);
			return [['string', $text], $next];
		}

		$token = self::patternToken(filter: $filter, pos: $pos);
		if ($token === null) {
			throw new InvalidArgumentException('$filter: unexpected "'.$char.'"');
		}

		return [$token, ($pos + strlen($token[1]))];
	}//end tokenAt()

	/**
	 * The first token pattern's token at a position, as its type and text, or null when none matches.
	 *
	 * @param string $filter The filter.
	 * @param int    $pos    The position.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private static function patternToken(string $filter, int $pos): ?array {
		foreach (self::TOKEN_PATTERNS as $type => $pattern) {
			if (preg_match($pattern, $filter, $match, 0, $pos) === 1) {
				return [$type, $match[0]];
			}
		}

		return null;
	}//end patternToken()

	/**
	 * A quoted string, `''` standing for one quote.
	 *
	 * @param string $filter The filter.
	 * @param int    $start  The position of the opening quote.
	 *
	 * @return array{0: string, 1: int} The text and the position after the closing quote.
	 */
	private static function quoted(string $filter, int $start): array {
		$text = '';
		$pos = ($start + 1);
		while (($quote = strpos($filter, "'", $pos)) !== false) {
			$text .= substr($filter, $pos, ($quote - $pos));
			if (($filter[($quote + 1)] ?? '') !== "'") {
				return [$text, ($quote + 1)];
			}

			// Two quotes in a row are one literal quote.
			$text .= "'";
			$pos = ($quote + 2);
		}

		throw new InvalidArgumentException('$filter: a quoted value is not closed');
	}//end quoted()
}//end class
