<?php

/**
 * Opis JSON Schema draft 2020-12 whose multipleOf checks exact decimals.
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

use Opis\JsonSchema\Parsers\Drafts\Draft202012;

/**
 * Draft 2020-12 with ExactMultipleOfKeywordParser in place of opis' own multipleOf parser.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class ExactDecimalDraft202012 extends Draft202012
{
	/**
	 * The draft's keyword parsers with the exact multipleOf parser.
	 *
	 * @return array<array-key, \Opis\JsonSchema\Parsers\KeywordParser> The keyword parsers.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	#[\Override]
	protected function getKeywordParsers(): array {
		return ExactMultipleOfParsers::swapInto(parsers: parent::getKeywordParsers());
	}//end getKeywordParsers()
}//end class
