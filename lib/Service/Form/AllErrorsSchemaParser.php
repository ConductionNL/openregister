<?php

/**
 * AllErrorsSchemaParser: an Opis schema parser that reports every error, as Ajv with allErrors does.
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
use Opis\JsonSchema\KeywordValidator;
use Opis\JsonSchema\Parsers\SchemaParser;
use Opis\JsonSchema\Parsers\Vocabulary;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\Schemas\ObjectSchema;

/**
 * Opis stops a schema at its first failing keyword group and an `allOf` at
 * its first failing branch, even with stopAtFirstError off. Ajv with
 * `allErrors` reports every failing branch. This parser swaps in an `allOf`
 * that tries every branch and an object schema that runs every group, so the
 * PHP path reports what the manifest validator of nextcloud-vue reports.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
final class AllErrorsSchemaParser extends SchemaParser {

	/**
	 * The drafts: draft 2020-12 with the collecting `allOf`, the others as Opis ships them.
	 *
	 * @param Vocabulary|null $extraVocabulary Extra keywords.
	 *
	 * @return array<string, \Opis\JsonSchema\Parsers\Draft> The drafts by version.
	 */
	#[\Override]
	protected function getDrafts(?Vocabulary $extraVocabulary): array {
		$drafts            = parent::getDrafts(extraVocabulary: $extraVocabulary);
		$drafts['2020-12'] = new AllErrorsDraft202012($extraVocabulary);

		return $drafts;
	}//end getDrafts()

	/**
	 * The parsed schema; an object schema runs every keyword group when the validator does not stop at the first error.
	 *
	 * @param SchemaInfo $info             The schema.
	 * @param KeywordValidator|null $keywordValidator The keyword validator, if any.
	 * @param array      $parsers          The keyword parsers.
	 * @param object     $shared           Shared parse state.
	 * @param bool       $hasRef           Whether the schema is a bare `$ref`.
	 *
	 * @return Schema The schema.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Overrides opis/json-schema SchemaParser::parseSchemaKeywords; the signature is the library's.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	#[\Override]
	protected function parseSchemaKeywords(
		SchemaInfo $info,
		?KeywordValidator $keywordValidator,
		array $parsers,
		object $shared,
		bool $hasRef=false
	): Schema {
		$schema = parent::parseSchemaKeywords(info: $info, keywordValidator: $keywordValidator, parsers: $parsers, shared: $shared, hasRef: $hasRef);
		if ($keywordValidator === null && get_class($schema) === ObjectSchema::class) {
			return new AllErrorsObjectSchema(schema: $schema);
		}

		return $schema;
	}//end parseSchemaKeywords()
}//end class
