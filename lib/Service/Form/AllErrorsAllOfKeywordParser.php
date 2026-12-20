<?php

/**
 * AllErrorsAllOfKeywordParser: parses `allOf` into a keyword that tries every branch.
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

use Opis\JsonSchema\Info\SchemaInfo;
use Opis\JsonSchema\Keyword;
use Opis\JsonSchema\Keywords\AllOfKeyword;
use Opis\JsonSchema\Parsers\Keywords\AllOfKeywordParser;
use Opis\JsonSchema\Parsers\SchemaParser;

/**
 * The `allOf` Opis parses, as an AllErrorsAllOfKeyword.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class AllErrorsAllOfKeywordParser extends AllOfKeywordParser {
	/**
	 * Constructor.
	 *
	 * Declared here, not inherited from opis's trait, so static analysis sees
	 * an ordinary constructor on this class.
	 *
	 * @param string $keyword The keyword this parser reads (`allOf`).
	 */
	public function __construct(string $keyword) {
		$this->keyword = $keyword;
	}//end __construct()

	/**
	 * Parse `allOf`.
	 *
	 * @param SchemaInfo   $info   The schema.
	 * @param SchemaParser $parser The parser.
	 * @param object       $shared Shared parse state.
	 *
	 * @return Keyword|null The keyword, or null when every branch is trivially true.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	#[\Override]
	public function parse(SchemaInfo $info, SchemaParser $parser, object $shared): ?Keyword {
		$keyword = parent::parse(info: $info, parser: $parser, shared: $shared);
		if ($keyword instanceof AllOfKeyword) {
			return AllErrorsAllOfKeyword::of(keyword: $keyword);
		}

		return $keyword;
	}//end parse()
}//end class
