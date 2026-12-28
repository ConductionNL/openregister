<?php

/**
 * RegexEntityDetector
 *
 * Detects personal data in text with the generic regex patterns: the
 * fast, local, privacy-friendly method of entity recognition.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * Matches the generic regex patterns against a text.
 *
 * Country-specific identifiers (a BSN, a Dutch plate) are not here: the enabled
 * jurisdiction pattern sets run after every method, see EntityRecognitionHandler::detectEntities().
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class RegexEntityDetector implements EntityVocabulary {

	/**
	 * The regex pattern definitions the regex method detects with: entity type, pattern,
	 * category and confidence.
	 *
	 * @var array<array{type: string, pattern: string, category: string, confidence: float}>
	 */
	private const PATTERNS = [
		[
			'type' => self::ENTITY_TYPE_EMAIL,
			'pattern' => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
			'category' => self::CATEGORY_PERSONAL_DATA,
			'confidence' => 0.9,
		],
		[
			'type' => self::ENTITY_TYPE_PHONE,
			// A phone number, not any run of digits: an international number
			// (+ or 00, a country code, 7-13 digits, an optional (0)), a Dutch
			// national one (0 and nine more digits) or a 3-3-4 number with
			// separators, each standing alone. The old `\+?[1-9]\d{1,14}` read
			// every year and amount as a phone (a PDF's CreationDate then
			// failed redaction) and cut '06-12345678' to '12345678'.
			'pattern' => '/(?<![\w+])(?:'
				.'(?:\+|00)[1-9]\d{0,2}(?:[\s.-]?\(0\))?(?:[\s.-]?\d){6,12}'
				.'|0(?:[\s.-]?\d){9}'
				.'|\(?\d{3}\)?[-.\s]\d{3}[-.\s]\d{4}'
				.')(?!\w)/',
			'category' => self::CATEGORY_PERSONAL_DATA,
			'confidence' => 0.7,
		],
		[
			'type' => self::ENTITY_TYPE_IBAN,
			'pattern' => '/[A-Z]{2}\d{2}[A-Z0-9]{4}\d{7}([A-Z0-9]?){0,16}/',
			'category' => self::CATEGORY_SENSITIVE_PII,
			'confidence' => 0.8,
		],
	];

	/**
	 * The regex pattern definitions.
	 *
	 * @return array<array{type: string, pattern: string, category: string, confidence: float}> Pattern definitions.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function patterns(): array {
		return self::PATTERNS;
	}//end patterns()

	/**
	 * Detect entities with the regex patterns, at or above the query's confidence.
	 *
	 * @param EntityDetectionQuery $query Text, entity filter and minimum confidence.
	 *
	 * @return array Detected entities with type, value, category, position, and confidence.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function detect(EntityDetectionQuery $query): array {
		$threshold = $query->confidenceThreshold;
		return array_filter(
			$this->match(query: $query),
			fn ($entity) => $entity['confidence'] >= $threshold
		);
	}//end detect()

	/**
	 * Match the generic regex patterns the query asks for.
	 *
	 * @param EntityDetectionQuery $query Text and entity filter.
	 *
	 * @return array Matched entities, unfiltered by confidence.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function match(EntityDetectionQuery $query): array {
		$entities = [];
		foreach (self::PATTERNS as $patternDef) {
			// Skip entity types not requested.
			if ($query->wants(type: $patternDef['type']) === false) {
				continue;
			}

			$entities = array_merge($entities, $this->matchPattern(patternDef: $patternDef, text: $query->text));
		}

		return $entities;
	}//end match()

	/**
	 * Match one regex pattern definition against the text.
	 *
	 * @param array  $patternDef Pattern definition (type, pattern, category, confidence).
	 * @param string $text       Text to analyse.
	 *
	 * @return array The entities the pattern matched.
	 */
	private function matchPattern(array $patternDef, string $text): array {
		$entities = [];
		if (preg_match_all($patternDef['pattern'], $text, $matches, PREG_OFFSET_CAPTURE) > 0) {
			foreach ($matches[0] as $match) {
				$entities[] = self::entityOf(patternDef: $patternDef, match: $match);
			}
		}

		return $entities;
	}//end matchPattern()

	/**
	 * One regex match as a detected entity.
	 *
	 * @param array $patternDef Pattern definition (type, pattern, category, confidence).
	 * @param array $match      The matched text and its byte offset.
	 *
	 * @return array The entity.
	 */
	private static function entityOf(array $patternDef, array $match): array {
		return [
			'type' => $patternDef['type'],
			'value' => $match[0],
			'category' => $patternDef['category'],
			'position_start' => $match[1],
			'position_end' => $match[1] + strlen($match[0]),
			'confidence' => $patternDef['confidence'],
		];
	}//end entityOf()

}//end class
