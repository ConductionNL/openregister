<?php

/**
 * ReportMetricTokens — the tokenizer of a calculated report metric.
 *
 * Splits a metric expression into numbers, quoted strings, names and
 * operators, refusing any character outside the grammar that
 * ReportMetricExpression parses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Turns a metric expression into `[kind, text]` tokens.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricTokens {
	/**
	 * One token: a number, a quoted string, a name or an operator, each in its own group.
	 *
	 * @var string
	 */
	private const TOKEN_PATTERN = '/\s*(?:(\d+(?:\.\d+)?)|\'([^\']*)\'|"([^"]*)"|(@?[A-Za-z_][A-Za-z0-9_.]*)|(!=|[-+*\/()=,]))/A';

	/**
	 * The token kind of each group of TOKEN_PATTERN but the last (an operator).
	 *
	 * @var array<int, string>
	 */
	private const TOKEN_KINDS = [1 => 'number', 2 => 'string', 3 => 'string', 4 => 'name'];

	/**
	 * The expression as tokens: numbers, strings, names, operators.
	 *
	 * @param string $expression The expression.
	 *
	 * @return array<int, array{0: string, 1: string}> `[kind, text]` pairs.
	 *
	 * @throws InvalidArgumentException On a character outside the grammar.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function of(string $expression): array {
		$tokens = [];
		$offset = 0;
		while (($match = self::nextMatch(expression: $expression, offset: $offset)) !== null) {
			$offset  += strlen($match[0]);
			$tokens[] = self::token(match: $match);
		}

		if ($tokens === []) {
			throw new InvalidArgumentException('The metric expression is empty');
		}

		return $tokens;
	}//end of()

	/**
	 * The match of the next token at an offset, or null when only whitespace is left.
	 *
	 * @param string $expression The expression.
	 * @param int    $offset     Where the next token starts.
	 *
	 * @return array<int, string|null>|null The match, or null at the end.
	 *
	 * @throws InvalidArgumentException On a character outside the grammar.
	 */
	private static function nextMatch(string $expression, int $offset): ?array {
		if (trim(substr($expression, $offset)) === '') {
			return null;
		}

		if (preg_match(self::TOKEN_PATTERN, $expression, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
			throw new InvalidArgumentException(sprintf('The metric expression cannot be read at "%s"', substr($expression, $offset, 10)));
		}

		return $match;
	}//end nextMatch()

	/**
	 * One token from a match of the tokenizer pattern (unmatched groups are null).
	 *
	 * @param array<int, string|null> $match The match.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function token(array $match): array {
		foreach (self::TOKEN_KINDS as $group => $kind) {
			if ($match[$group] !== null) {
				return [$kind, $match[$group]];
			}
		}

		return ['op', (string)$match[5]];
	}//end token()
}//end class
