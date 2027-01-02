<?php

/**
 * OpenRegister ReportConditionTokens
 *
 * The tokens of a report condition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Splits the text of a report condition into tokens.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportConditionTokens {

	/**
	 * One token: an hour offset (`- 6h`), a number, a quoted string, a name or an operator.
	 *
	 * @var string
	 */
	private const PATTERN = '/\s*(?:([+-]\s*\d+h)(?![A-Za-z0-9_.])|(-?\d+(?:\.\d+)?)|\'([^\']*)\'|"([^"]*)"'
		.'|(@?[A-Za-z_][A-Za-z0-9_.]*)|(<=|>=|!=|<>|[<>=()]))/A';

	/**
	 * Split a condition into tokens.
	 *
	 * @param string $condition The condition.
	 *
	 * @return array<int, array{0: string, 1: string}> Pairs of kind and text.
	 *
	 * @throws InvalidArgumentException When the condition is empty or has an unknown character.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function read(string $condition): array {
		$tokens = [];
		$offset = 0;
		while (trim(substr($condition, $offset)) !== '') {
			if (preg_match(self::PATTERN, $condition, $match, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {
				throw new InvalidArgumentException('The condition cannot be read from `'.trim(substr($condition, $offset)).'`');
			}

			$offset  += strlen($match[0]);
			$tokens[] = self::token(match: $match);
		}

		if ($tokens === []) {
			throw new InvalidArgumentException('The condition is empty');
		}

		return $tokens;
	}//end read()

	/**
	 * One token from a match.
	 *
	 * @param array<int, string|null> $match The match.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function token(array $match): array {
		$kinds = [1 => 'offset', 2 => 'number', 3 => 'string', 4 => 'string', 5 => 'name'];
		foreach ($kinds as $group => $kind) {
			if ($match[$group] !== null) {
				return [$kind, $match[$group]];
			}
		}

		$operator = (string) $match[6];
		if ($operator === '<>') {
			$operator = '!=';
		}

		return ['op', $operator];
	}//end token()
}//end class
