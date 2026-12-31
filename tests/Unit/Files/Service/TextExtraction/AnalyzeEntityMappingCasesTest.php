<?php

/**
 * Direct tests for AnalyzeEntityMapping: the request body and entity rows of an analyze call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeDialect;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEntityMapping;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeRequest;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The entity-name translation each way, the confidence filter and the row each result becomes.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEntityMapping::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeDialect::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery::class)]
final class AnalyzeEntityMappingCasesTest extends TestCase {

	private const TEXT = 'Jan Jansen woont in Utrecht, mail jan@example.org.';

	/**
	 * A Presidio-style request: English, no name map of its own.
	 *
	 * @param array<int, string>|null $types     The entity types asked for.
	 * @param float                   $threshold The confidence threshold.
	 *
	 * @return AnalyzeRequest
	 */
	private static function presidio(?array $types, float $threshold=0.5): AnalyzeRequest {
		return new AnalyzeRequest(
			query: new EntityDetectionQuery(text: self::TEXT, entityTypes: $types, confidenceThreshold: $threshold),
			dialect: new AnalyzeDialect(language: 'en', nameMap: null, method: EntityRecognitionHandler::METHOD_PRESIDIO, defaultConfidence: 0.6)
		);
	}//end presidio()

	/**
	 * Without an entity filter the body holds only the text and the language.
	 *
	 * @return void
	 */
	public function testWithoutAFilterTheBodyIsTextAndLanguage(): void {
		$mapping = new AnalyzeEntityMapping();

		$this->assertSame(['text' => self::TEXT, 'language' => 'en'], $mapping->requestBody(request: self::presidio(types: null)));
		$this->assertSame(['text' => self::TEXT, 'language' => 'en'], $mapping->requestBody(request: self::presidio(types: [])));
	}//end testWithoutAFilterTheBodyIsTextAndLanguage()

	/**
	 * Presidio's names replace ours, in order, and a type Presidio has no name for is left out.
	 *
	 * @return void
	 */
	public function testPresidioGetsItsOwnEntityNames(): void {
		$body = (new AnalyzeEntityMapping())->requestBody(
			request: self::presidio(
				types: [
					EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
					EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE,
					EntityRecognitionHandler::ENTITY_TYPE_PHONE,
					EntityRecognitionHandler::ENTITY_TYPE_SSN,
				]
			)
		);

		$this->assertSame(['EMAIL_ADDRESS', 'PHONE_NUMBER', 'US_SSN'], $body['entities']);
	}//end testPresidioGetsItsOwnEntityNames()

	/**
	 * A filter of only unmappable types sends no `entities` key, so the backend is not asked for an empty list.
	 *
	 * @return void
	 */
	public function testAFilterOfUnmappableTypesSendsNoEntities(): void {
		$body = (new AnalyzeEntityMapping())->requestBody(request: self::presidio(types: [EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE]));

		$this->assertArrayNotHasKey('entities', $body);
	}//end testAFilterOfUnmappableTypesSendsNoEntities()

	/**
	 * The OpenAnonymiser request is Dutch, uses its own names (EMAIL, IBAN, ADDRESS) and defaults to 0.85 confidence.
	 *
	 * @return void
	 */
	public function testTheOpenAnonymiserRequestUsesItsOwnDialect(): void {
		$mapping = new AnalyzeEntityMapping();
		$query   = new EntityDetectionQuery(
			text: self::TEXT,
			entityTypes: [
				EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
				EntityRecognitionHandler::ENTITY_TYPE_IBAN,
				EntityRecognitionHandler::ENTITY_TYPE_ADDRESS,
				EntityRecognitionHandler::ENTITY_TYPE_SSN,
			],
			confidenceThreshold: 0.5
		);

		$request = $mapping->openAnonymiserRequest(query: $query);

		$this->assertSame($query, $request->query);
		$this->assertSame('nl', $request->dialect->language);
		$this->assertSame(EntityRecognitionHandler::METHOD_OPENANONYMISER, $request->dialect->method);
		$this->assertSame(0.85, $request->dialect->defaultConfidence);
		$this->assertSame(['text' => self::TEXT, 'language' => 'nl', 'entities' => ['EMAIL', 'IBAN', 'ADDRESS']], $mapping->requestBody(request: $request));
	}//end testTheOpenAnonymiserRequestUsesItsOwnDialect()

	/**
	 * Backend names map back to ours; names without an equivalent are kept as the backend gave them.
	 *
	 * @return void
	 */
	public function testBackendNamesMapBack(): void {
		$mapping = new AnalyzeEntityMapping();

		$this->assertSame(EntityRecognitionHandler::ENTITY_TYPE_EMAIL, $mapping->typeFromBackend(presidioType: 'EMAIL_ADDRESS'));
		$this->assertSame(EntityRecognitionHandler::ENTITY_TYPE_SSN, $mapping->typeFromBackend(presidioType: 'US_SSN'));
		$this->assertSame('CREDIT_CARD', $mapping->typeFromBackend(presidioType: 'CREDIT_CARD'));
		$this->assertSame('MEDICAL_LICENSE', $mapping->typeFromBackend(presidioType: 'MEDICAL_LICENSE'));
	}//end testBackendNamesMapBack()

	/**
	 * A result becomes a row with our type, its category, its value cut from the text, its positions, its score and
	 * the method; a result below the threshold is dropped.
	 *
	 * @return void
	 */
	public function testResultsBecomeRowsAndLowScoresAreDropped(): void {
		$rows = (new AnalyzeEntityMapping())->entities(
			apiResults: [
				['entity_type' => 'PERSON', 'start' => 0, 'end' => 10, 'score' => 0.9],
				['entity_type' => 'LOCATION', 'start' => 20, 'end' => 27, 'score' => 0.4],
				['entity_type' => 'EMAIL_ADDRESS', 'start' => 34, 'end' => 49, 'score' => 0.5],
			],
			request: self::presidio(types: null)
		);

		$this->assertSame(
			[
				[
					'type'           => EntityRecognitionHandler::ENTITY_TYPE_PERSON,
					'value'          => 'Jan Jansen',
					'category'       => EntityRecognitionHandler::CATEGORY_PERSONAL_DATA,
					'position_start' => 0,
					'position_end'   => 10,
					'confidence'     => 0.9,
					'method'         => EntityRecognitionHandler::METHOD_PRESIDIO,
				],
				[
					'type'           => EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
					'value'          => 'jan@example.org',
					'category'       => EntityRecognitionHandler::CATEGORY_PERSONAL_DATA,
					'position_start' => 34,
					'position_end'   => 49,
					'confidence'     => 0.5,
					'method'         => EntityRecognitionHandler::METHOD_PRESIDIO,
				],
			],
			$rows
		);
	}//end testResultsBecomeRowsAndLowScoresAreDropped()

	/**
	 * A result without a score takes the dialect's default, a `text` field wins over the cut, and a result without
	 * positions or type is an UNKNOWN contextual row at 0..0.
	 *
	 * @return void
	 */
	public function testMissingFieldsFallBack(): void {
		$rows = (new AnalyzeEntityMapping())->entities(
			apiResults: [
				['entity_type' => 'IBAN_CODE', 'start' => 0, 'end' => 3, 'text' => 'NL91ABNA0417164300'],
				[],
			],
			request: self::presidio(types: null)
		);

		$this->assertSame(
			['IBAN', 'NL91ABNA0417164300', EntityRecognitionHandler::CATEGORY_SENSITIVE_PII, 0.6],
			[$rows[0]['type'], $rows[0]['value'], $rows[0]['category'], $rows[0]['confidence']]
		);
		$this->assertSame(
			['UNKNOWN', '', EntityRecognitionHandler::CATEGORY_CONTEXTUAL_DATA, 0, 0],
			[$rows[1]['type'], $rows[1]['value'], $rows[1]['category'], $rows[1]['position_start'], $rows[1]['position_end']]
		);
	}//end testMissingFieldsFallBack()

	/**
	 * A default confidence below the threshold drops a result that carries no score.
	 *
	 * @return void
	 */
	public function testAnUnscoredResultBelowTheThresholdIsDropped(): void {
		$rows = (new AnalyzeEntityMapping())->entities(
			apiResults: [['entity_type' => 'PERSON', 'start' => 0, 'end' => 3]],
			request: self::presidio(types: null, threshold: 0.7)
		);

		$this->assertSame([], $rows);
	}//end testAnUnscoredResultBelowTheThresholdIsDropped()
}//end class
