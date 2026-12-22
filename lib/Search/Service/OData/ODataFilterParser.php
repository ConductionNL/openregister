<?php

/**
 * Parses the tokens of an OData `$filter` into comparisons.
 *
 * Split out of ODataQueryTranslator, which turns the comparisons into search
 * parameters. Reads `<name> <op> <value>` comparisons joined by `and`, in
 * brackets or not, and refuses `or`, `not`, functions and null.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use InvalidArgumentException;

/**
 * The parser of the OData filter subset the translator reads: comparisons joined by `and`, in brackets or not.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataFilterParser {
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
	 * Constructor.
	 *
	 * @param list<string> $operators The comparison operators the filter may use, lower case.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(private readonly array $operators) {
	}//end __construct()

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
		$this->tokens = (new ODataFilterLexer())->tokens(filter: $filter);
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
		if (in_array($operator, $this->operators, true) === false) {
			throw new InvalidArgumentException('$filter: "'.$operator.'" is not one of '.implode(', ', $this->operators));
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
}//end class
