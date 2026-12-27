<?php

/**
 * AnalyzeEntityMapping: translates entity types and detection results between our vocabulary and an analyze backend's.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * Builds the analyze request body and reads the backend's results back as our entities.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
class AnalyzeEntityMapping {

	/**
	 * Our entity types as Presidio names them.
	 *
	 * @var array<string, string>
	 */
	private const TO_PRESIDIO = [
		EntityRecognitionHandler::ENTITY_TYPE_PERSON => 'PERSON',
		EntityRecognitionHandler::ENTITY_TYPE_ORGANIZATION => 'ORGANIZATION',
		EntityRecognitionHandler::ENTITY_TYPE_LOCATION => 'LOCATION',
		EntityRecognitionHandler::ENTITY_TYPE_EMAIL => 'EMAIL_ADDRESS',
		EntityRecognitionHandler::ENTITY_TYPE_PHONE => 'PHONE_NUMBER',
		EntityRecognitionHandler::ENTITY_TYPE_DATE => 'DATE_TIME',
		EntityRecognitionHandler::ENTITY_TYPE_IBAN => 'IBAN_CODE',
		EntityRecognitionHandler::ENTITY_TYPE_SSN => 'US_SSN',
		EntityRecognitionHandler::ENTITY_TYPE_IP_ADDRESS => 'IP_ADDRESS',
	];

	/**
	 * Presidio's entity types as we name them; a type not listed keeps its Presidio name.
	 *
	 * @var array<string, string>
	 */
	private const FROM_PRESIDIO = [
		'PERSON' => EntityRecognitionHandler::ENTITY_TYPE_PERSON,
		'ORGANIZATION' => EntityRecognitionHandler::ENTITY_TYPE_ORGANIZATION,
		'LOCATION' => EntityRecognitionHandler::ENTITY_TYPE_LOCATION,
		'EMAIL_ADDRESS' => EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
		'PHONE_NUMBER' => EntityRecognitionHandler::ENTITY_TYPE_PHONE,
		'DATE_TIME' => EntityRecognitionHandler::ENTITY_TYPE_DATE,
		'IBAN_CODE' => EntityRecognitionHandler::ENTITY_TYPE_IBAN,
		'US_SSN' => EntityRecognitionHandler::ENTITY_TYPE_SSN,
		'IP_ADDRESS' => EntityRecognitionHandler::ENTITY_TYPE_IP_ADDRESS,
		'CREDIT_CARD' => 'CREDIT_CARD',
		'CRYPTO' => 'CRYPTO',
		'URL' => 'URL',
		'NRP' => 'NRP',
	];

	/**
	 * Our entity types in anonymiq's (OpenAnonymiser's) own vocabulary.
	 *
	 * Anonymiq validates `entities` against its SUPPORTED_PII_ENTITIES_TO_ANONYMIZE
	 * (anonymiq `src/api/config.py`) and answers 422 to any other name, so the
	 * Presidio names (`EMAIL_ADDRESS`, `IBAN_CODE`, `US_SSN`) must not be sent
	 * to it (or#4115). A type it does not know is left out.
	 *
	 * @var array<string, string>
	 */
	private const OPENANONYMISER_ENTITY_NAMES = [
		EntityRecognitionHandler::ENTITY_TYPE_PERSON => 'PERSON',
		EntityRecognitionHandler::ENTITY_TYPE_LOCATION => 'LOCATION',
		EntityRecognitionHandler::ENTITY_TYPE_PHONE => 'PHONE_NUMBER',
		EntityRecognitionHandler::ENTITY_TYPE_EMAIL => 'EMAIL',
		EntityRecognitionHandler::ENTITY_TYPE_ORGANIZATION => 'ORGANIZATION',
		EntityRecognitionHandler::ENTITY_TYPE_IBAN => 'IBAN',
		EntityRecognitionHandler::ENTITY_TYPE_DATE => 'DATE_TIME',
		EntityRecognitionHandler::ENTITY_TYPE_ADDRESS => 'ADDRESS',
	];

	/**
	 * The analyze request for OpenAnonymiser: Dutch, anonymiq's entity names, 0.85 for a missing score.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return AnalyzeRequest
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function openAnonymiserRequest(EntityDetectionQuery $query): AnalyzeRequest {
		return new AnalyzeRequest(
			query: $query,
			dialect: new AnalyzeDialect(
				language: 'nl',
				nameMap: self::OPENANONYMISER_ENTITY_NAMES,
				method: EntityRecognitionHandler::METHOD_OPENANONYMISER,
				defaultConfidence: 0.85
			)
		);
	}//end openAnonymiserRequest()

	/**
	 * Build the request body for an analyze endpoint.
	 *
	 * @param AnalyzeRequest $request The query and the backend's dialect.
	 *
	 * @return array The text, the language and, when the query filters types, the backend's entity names.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function requestBody(AnalyzeRequest $request): array {
		$query       = $request->query;
		$requestBody = ['text' => $query->text, 'language' => $request->dialect->language];

		// Add entity types filter if specified.
		if ($query->hasEntityFilter() === false) {
			return $requestBody;
		}

		$names = $this->backendEntityNames(entityTypes: $query->entityTypes, nameMap: $request->dialect->nameMap);
		if (empty($names) === false) {
			$requestBody['entities'] = $names;
		}

		return $requestBody;
	}//end requestBody()

	/**
	 * Convert API entity detection results to our internal entity format.
	 *
	 * Handles both Presidio-style and OpenAnonymiser-style result arrays, extracting
	 * entity type, value, position, and confidence for each detected entity.
	 *
	 * @param array          $apiResults Array of entity detection results from the API.
	 * @param AnalyzeRequest $request    The analysed text, the minimum confidence to include, the detection
	 *                                   method and the default confidence for a missing score.
	 *
	 * @return array Array of entities in our internal format.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function entities(array $apiResults, AnalyzeRequest $request): array {
		$entities = [];
		foreach ($apiResults as $result) {
			$score = $result['score'] ?? $request->dialect->defaultConfidence;

			// Skip low confidence results.
			if ($score < $request->query->confidenceThreshold) {
				continue;
			}

			$entities[] = $this->apiResultEntity(result: ['score' => $score] + $result, request: $request);
		}//end foreach

		return $entities;
	}//end entities()

	/**
	 * Map Presidio entity type to our entity type.
	 *
	 * @param string $presidioType Presidio entity type.
	 *
	 * @return string Our entity type.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function typeFromBackend(string $presidioType): string {
		return (self::FROM_PRESIDIO[$presidioType] ?? $presidioType);
	}//end typeFromBackend()

	/**
	 * Translate our entity types into the backend's names.
	 *
	 * @param array                      $entityTypes Our entity types.
	 * @param array<string, string>|null $nameMap     Our type to the backend's name; null uses Presidio's names.
	 *
	 * @return array The backend's entity names; types it does not know are dropped.
	 */
	private function backendEntityNames(array $entityTypes, ?array $nameMap): array {
		if ($nameMap === null) {
			return $this->mapToPresidioEntityTypes(entityTypes: $entityTypes);
		}

		return array_values(
			array_filter(
				array_map(static fn ($type) => ($nameMap[$type] ?? null), $entityTypes),
				static fn ($name) => $name !== null
			)
		);
	}//end backendEntityNames()

	/**
	 * One API detection result, with its score settled, as an entity in our internal format.
	 *
	 * @param array          $result  The result: entity_type, start, end, optional text and its score.
	 * @param AnalyzeRequest $request The analysed text and the detection method.
	 *
	 * @return array The entity.
	 */
	private function apiResultEntity(array $result, AnalyzeRequest $request): array {
		$start = $result['start'] ?? 0;
		$end = $result['end'] ?? 0;
		$entityType = $this->typeFromBackend(presidioType: $result['entity_type'] ?? 'UNKNOWN');

		return [
			'type' => $entityType,
			// Use 'text' field if available (OpenAnonymiser), otherwise extract from source text.
			'value' => $result['text'] ?? substr($request->query->text, $start, ($end - $start)),
			'category' => EntityCategory::forType(type: $entityType),
			'position_start' => $start,
			'position_end' => $end,
			'confidence' => $result['score'],
			'method' => $request->dialect->method,
		];
	}//end apiResultEntity()

	/**
	 * Map our entity types to Presidio entity types.
	 *
	 * @param array $entityTypes Our entity types.
	 *
	 * @return array Presidio entity types.
	 */
	private function mapToPresidioEntityTypes(array $entityTypes): array {
		$mapping = self::TO_PRESIDIO;

		$presidioTypes = [];
		foreach ($entityTypes as $type) {
			if (isset($mapping[$type]) === true) {
				$presidioTypes[] = $mapping[$type];
			}
		}

		return $presidioTypes;
	}//end mapToPresidioEntityTypes()
}//end class
