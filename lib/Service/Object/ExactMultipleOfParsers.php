<?php

/**
 * Puts the exact multipleOf parser into a draft's keyword parser list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-validation/spec.md
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Opis\JsonSchema\Parsers\Keywords\MultipleOfKeywordParser;

/**
 * Swaps opis's multipleOf parser for ExactMultipleOfKeywordParser in a parser list.
 *
 * A pure function over its argument; every draft in ExactDecimalSchemaParser
 * makes the same swap through it.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class ExactMultipleOfParsers {
	/**
	 * Replace opis's multipleOf parser in a draft's keyword parser list.
	 *
	 * @param array<int, mixed> $parsers The draft's keyword parsers.
	 *
	 * @return array<int, mixed> The same list with the exact parser in its place.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public static function swapInto(array $parsers): array {
		foreach ($parsers as $index => $parser) {
			if ($parser instanceof MultipleOfKeywordParser) {
				$parsers[$index] = new ExactMultipleOfKeywordParser(keyword: 'multipleOf');
			}
		}

		return $parsers;
	}//end swapInto()
}//end class
