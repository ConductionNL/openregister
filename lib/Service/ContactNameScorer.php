<?php

/**
 * Scores how well a search hit matches a display name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The name-scoring half of {@see ContactMatchingService}, split out of it: which parts
 * of a display name are searched for, how many of them a hit carries in its name-like
 * properties, and the confidence that gives.
 *
 * @spec exclude helper split out of ContactMatchingService, no capability of its own
 */
final class ContactNameScorer {

	/**
	 * Constructor.
	 *
	 * @param list<string> $nameProperties Substrings of a property name that mark it as a name field.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly array $nameProperties,
	) {
	}//end __construct()

	/**
	 * The parts of a display name longer than one character, in order.
	 *
	 * @param string $name The trimmed display name.
	 *
	 * @return array<int, string> The name parts.
	 *
	 * @spec exclude helper moved out of ContactMatchingService, no capability of its own
	 */
	public function parts(string $name): array {
		return array_values(
			array_filter(
				explode(' ', $name),
				static function (string $part): bool {
					return strlen($part) > 1;
				}
			)
		);
	}//end parts()

	/**
	 * The confidence of a name match: higher when every name part matched.
	 *
	 * @param int $matchedParts The name parts the result matched.
	 * @param int $totalParts   The name parts searched for.
	 *
	 * @return float 0.7 for a full match, else 0.4.
	 *
	 * @spec exclude helper moved out of ContactMatchingService, no capability of its own
	 */
	public function confidence(int $matchedParts, int $totalParts): float {
		if ($matchedParts === $totalParts) {
			return 0.7;
		}

		return 0.4;
	}//end confidence()

	/**
	 * Count how many name parts appear in name-like properties.
	 *
	 * @param array $result    The search result object
	 * @param array $nameParts The name parts to look for
	 *
	 * @return int Number of name parts that match
	 *
	 * @spec exclude helper moved out of ContactMatchingService, no capability of its own
	 */
	public function matchedParts(array $result, array $nameParts): int {
		$matchedParts       = 0;
		$concatenatedValues = $this->nameValues(result: $result);

		foreach ($nameParts as $part) {
			if (stripos($concatenatedValues, strtolower($part)) !== false) {
				$matchedParts++;
			}
		}

		return $matchedParts;
	}//end matchedParts()

	/**
	 * The lower-cased string values of all name-like properties, each prefixed by a space.
	 *
	 * @param array<string,mixed> $result The search result.
	 *
	 * @return string
	 */
	private function nameValues(array $result): string {
		$concatenatedValues = '';

		foreach ($result as $key => $value) {
			if (is_string($value) === false) {
				continue;
			}

			if ($this->isNameProperty(key: $key) === true) {
				$concatenatedValues .= ' '.strtolower($value);
			}
		}

		return $concatenatedValues;
	}//end nameValues()

	/**
	 * Whether a property name looks like a name field.
	 *
	 * @param int|string $key The property name.
	 *
	 * @return bool
	 */
	private function isNameProperty(int|string $key): bool {
		$keyLower = strtolower((string) $key);
		foreach ($this->nameProperties as $pattern) {
			if (str_contains($keyLower, strtolower($pattern)) === true) {
				return true;
			}
		}

		return false;
	}//end isNameProperty()
}//end class
