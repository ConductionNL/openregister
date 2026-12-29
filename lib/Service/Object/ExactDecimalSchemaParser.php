<?php

/**
 * Opis schema parser whose drafts check multipleOf on exact decimals.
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

use Opis\JsonSchema\Parsers\SchemaParser;
use Opis\JsonSchema\Parsers\Vocabulary;

/**
 * The opis schema parser with ExactMultipleOfKeywordParser in every draft.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class ExactDecimalSchemaParser extends SchemaParser {
	/**
	 * The four drafts opis supports, each with the exact multipleOf parser.
	 *
	 * @param Vocabulary|null $extraVocabulary Extra keywords for every draft.
	 *
	 * @return array<string, mixed> The drafts keyed by version.
	 */
	#[\Override]
	protected function getDrafts(?Vocabulary $extraVocabulary): array {
		return [
			'06'      => new ExactDecimalDraft06(extraVocabulary: $extraVocabulary),
			'07'      => new ExactDecimalDraft07(extraVocabulary: $extraVocabulary),
			'2019-09' => new ExactDecimalDraft201909(extraVocabulary: $extraVocabulary),
			'2020-12' => new ExactDecimalDraft202012(extraVocabulary: $extraVocabulary),
		];
	}//end getDrafts()
}//end class
