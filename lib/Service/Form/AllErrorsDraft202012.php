<?php

/**
 * AllErrorsDraft202012: draft 2020-12 whose `allOf` tries every branch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use Opis\JsonSchema\Parsers\Drafts\Draft202012;
use Opis\JsonSchema\Parsers\Keywords\AllOfKeywordParser;

/**
 * Draft 2020-12 as Opis ships it, its `allOf` parser replaced by AllErrorsAllOfKeywordParser.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class AllErrorsDraft202012 extends Draft202012 {

	/**
	 * The keyword parsers, with the collecting `allOf`.
	 *
	 * @return array<int, \Opis\JsonSchema\Parsers\KeywordParser> The parsers.
	 */
	#[\Override]
	protected function getKeywordParsers(): array {
		$parsers = parent::getKeywordParsers();
		foreach ($parsers as $index => $parser) {
			if (get_class($parser) === AllOfKeywordParser::class) {
				$parsers[$index] = new AllErrorsAllOfKeywordParser('allOf');
			}
		}

		return $parsers;
	}//end getKeywordParsers()
}//end class
