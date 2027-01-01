<?php

/**
 * Unit tests for AnalyzeEntityMapping.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeDialect;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeEntityMapping;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeRequest;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnalyzeEntityMapping: the analyze request body and the mapping of the backend's results.
 */
class AnalyzeEntityMappingTest extends TestCase {

	/**
	 * The mapping under test.
	 *
	 * @var AnalyzeEntityMapping
	 */
	private AnalyzeEntityMapping $mapping;

	/**
	 * Build the mapping.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapping = new AnalyzeEntityMapping();
	}

	/**
	 * A Presidio-dialect request (no name map) for this query.
	 *
	 * @param EntityDetectionQuery $query The query.
	 *
	 * @return AnalyzeRequest
	 */
	private function presidio(EntityDetectionQuery $query): AnalyzeRequest {
		return new AnalyzeRequest(
			query: $query,
			dialect: new AnalyzeDialect(language: 'en', nameMap: null, method: 'presidio', defaultConfidence: 0.6)
		);
	}

	/**
	 * The OpenAnonymiser request is Dutch, uses its own entity names and its own method and default confidence.
	 *
	 * @return void
	 */
	public function testOpenAnonymiserRequest(): void {
		$query   = new EntityDetectionQuery(text: 'Jan woont hier', entityTypes: null, confidenceThreshold: 0.5);
		$request = $this->mapping->openAnonymiserRequest($query);

		$this->assertSame($query, $request->query);
		$this->assertSame('nl', $request->dialect->language);
		$this->assertSame(EntityRecognitionHandler::METHOD_OPENANONYMISER, $request->dialect->method);
		$this->assertSame(0.85, $request->dialect->defaultConfidence);
		$this->assertSame('EMAIL', $request->dialect->nameMap[EntityRecognitionHandler::ENTITY_TYPE_EMAIL]);
		$this->assertSame('ADDRESS', $request->dialect->nameMap[EntityRecognitionHandler::ENTITY_TYPE_ADDRESS]);
	}

	/**
	 * Without an entity filter the body carries only the text and the language.
	 *
	 * @return void
	 */
	public function testRequestBodyWithoutAFilter(): void {
		foreach ([null, []] as $types) {
			$body = $this->mapping->requestBody($this->presidio(new EntityDetectionQuery(text: 'abc', entityTypes: $types, confidenceThreshold: 0.5)));
			$this->assertSame(['text' => 'abc', 'language' => 'en'], $body);
		}
	}

	/**
	 * The Presidio dialect names the filtered types the Presidio way and drops types it does not know.
	 *
	 * @return void
	 */
	public function testPresidioRequestBodyMapsTheFilter(): void {
		$query = new EntityDetectionQuery(
			text: 'abc',
			entityTypes: [EntityRecognitionHandler::ENTITY_TYPE_EMAIL, 'UNKNOWN', EntityRecognitionHandler::ENTITY_TYPE_IBAN],
			confidenceThreshold: 0.5
		);
		$this->assertSame(
			['text' => 'abc', 'language' => 'en', 'entities' => ['EMAIL_ADDRESS', 'IBAN_CODE']],
			$this->mapping->requestBody($this->presidio($query))
		);
	}

	/**
	 * A dialect with a name map uses that map; a filter it cannot name adds no entities key.
	 *
	 * @return void
	 */
	public function testNameMapRequestBody(): void {
		$named = new EntityDetectionQuery(
			text: 't',
			entityTypes: [EntityRecognitionHandler::ENTITY_TYPE_EMAIL, EntityRecognitionHandler::ENTITY_TYPE_PERSON, 'UNKNOWN'],
			confidenceThreshold: 0.5
		);
		$this->assertSame(
			['text' => 't', 'language' => 'nl', 'entities' => ['EMAIL', 'PERSON']],
			$this->mapping->requestBody($this->mapping->openAnonymiserRequest($named))
		);

		$unnamed = new EntityDetectionQuery(text: 't', entityTypes: ['UNKNOWN'], confidenceThreshold: 0.5);
		$this->assertSame(['text' => 't', 'language' => 'nl'], $this->mapping->requestBody($this->mapping->openAnonymiserRequest($unnamed)));
	}

	/**
	 * Backend types map back to ours; types we have no name for pass through.
	 *
	 * @return void
	 */
	public function testTypeFromBackend(): void {
		$this->assertSame(EntityRecognitionHandler::ENTITY_TYPE_EMAIL, $this->mapping->typeFromBackend('EMAIL_ADDRESS'));
		$this->assertSame(EntityRecognitionHandler::ENTITY_TYPE_IBAN, $this->mapping->typeFromBackend('IBAN_CODE'));
		$this->assertSame('CREDIT_CARD', $this->mapping->typeFromBackend('CREDIT_CARD'));
		$this->assertSame('SOMETHING_NEW', $this->mapping->typeFromBackend('SOMETHING_NEW'));
	}

	/**
	 * Results under the threshold are dropped; the rest become entities with type, value, category, span and method.
	 *
	 * @return void
	 */
	public function testEntitiesFilterAndMapTheResults(): void {
		$request  = $this->presidio(new EntityDetectionQuery(text: 'Mail jan@example.nl now', entityTypes: null, confidenceThreshold: 0.5));
		$entities = $this->mapping->entities(
			[
				['entity_type' => 'EMAIL_ADDRESS', 'start' => 5, 'end' => 19, 'score' => 0.9],
				['entity_type' => 'PERSON', 'start' => 5, 'end' => 8, 'score' => 0.3, 'text' => 'jan'],
				['entity_type' => 'IBAN_CODE', 'start' => 0, 'end' => 4, 'text' => 'NL00'],
			],
			$request
		);

		$this->assertSame(
			[
				[
					'type'           => EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
					'value'          => 'jan@example.nl',
					'category'       => EntityRecognitionHandler::CATEGORY_PERSONAL_DATA,
					'position_start' => 5,
					'position_end'   => 19,
					'confidence'     => 0.9,
					'method'         => 'presidio',
				],
				[
					'type'           => EntityRecognitionHandler::ENTITY_TYPE_IBAN,
					'value'          => 'NL00',
					'category'       => EntityRecognitionHandler::CATEGORY_SENSITIVE_PII,
					'position_start' => 0,
					'position_end'   => 4,
					'confidence'     => 0.6,
					'method'         => 'presidio',
				],
			],
			$entities
		);
	}

	/**
	 * A result without a score takes the dialect's default, and is dropped when that is under the threshold.
	 *
	 * @return void
	 */
	public function testADefaultScoreUnderTheThresholdIsDropped(): void {
		$request = $this->presidio(new EntityDetectionQuery(text: 'x', entityTypes: null, confidenceThreshold: 0.7));
		$this->assertSame([], $this->mapping->entities([['entity_type' => 'PERSON', 'start' => 0, 'end' => 1]], $request));
	}

	/**
	 * A result without a type is UNKNOWN; without a span it covers nothing.
	 *
	 * @return void
	 */
	public function testAResultWithoutTypeOrSpan(): void {
		$request  = $this->presidio(new EntityDetectionQuery(text: 'x', entityTypes: null, confidenceThreshold: 0.1));
		$entities = $this->mapping->entities([['score' => 0.5]], $request);
		$this->assertSame('UNKNOWN', $entities[0]['type']);
		$this->assertSame('', $entities[0]['value']);
		$this->assertSame(0, $entities[0]['position_start']);
		$this->assertSame(0, $entities[0]['position_end']);
	}
}
