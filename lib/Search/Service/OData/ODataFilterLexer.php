<?php

/**
 * Splits an OData `$filter` into tokens.
 *
 * Split out of ODataQueryTranslator, which parses the tokens into
 * comparisons. Strings are single-quoted with `''` standing for one quote;
 * names, numbers and dates are matched by pattern; whitespace is dropped.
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
 * The lexer of the OData filter subset the translator reads.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataFilterLexer {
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
	 * Split a filter into tokens.
	 *
	 * @param string $filter The filter.
	 *
	 * @return list<array{0: string, 1: string}> Each a type (`name`, `string`, `number`, `date`, `(`, `)` or `,`) and its text.
	 *
	 * @throws InvalidArgumentException On a character no token starts with, or an unclosed string.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function tokens(string $filter): array {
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
	}//end tokens()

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
		$pos  = ($start + 1);
		while ($pos < strlen($filter)) {
			[$piece, $step, $closed] = self::quotedStep(filter: $filter, pos: $pos);
			if ($closed === true) {
				return [$text, ($pos + 1)];
			}

			$text .= $piece;
			$pos  += $step;
		}

		throw new InvalidArgumentException('$filter: a quoted value is not closed');
	}//end quoted()

	/**
	 * One step inside a quoted string: a plain character, an escaped quote (`''`), or the closing quote.
	 *
	 * @param string $filter The filter.
	 * @param int    $pos    The position inside the string.
	 *
	 * @return array{0: string, 1: int, 2: bool} The text it adds, how far it moves, and whether it closes the string.
	 */
	private static function quotedStep(string $filter, int $pos): array {
		if ($filter[$pos] !== "'") {
			return [$filter[$pos], 1, false];
		}

		if (($filter[($pos + 1)] ?? '') === "'") {
			return ["'", 2, false];
		}

		return ['', 1, true];
	}//end quotedStep()
}//end class
