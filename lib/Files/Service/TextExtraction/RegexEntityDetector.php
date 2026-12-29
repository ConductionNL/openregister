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
	 * The regex pattern definitions, read once from regex-entity-patterns.json beside this class.
	 *
	 * @var array<array{type: string, pattern: string, category: string, confidence: float}>|null
	 */
	private static ?array $patterns = null;

	/**
	 * The regex pattern definitions.
	 *
	 * @return array<array{type: string, pattern: string, category: string, confidence: float}> Pattern definitions.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function patterns(): array {
		if (self::$patterns === null) {
			$json = (string)file_get_contents(__DIR__ . '/regex-entity-patterns.json');
			self::$patterns = json_decode($json, true, 4, JSON_THROW_ON_ERROR)['patterns'];
		}

		return self::$patterns;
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
		foreach ($this->patterns() as $patternDef) {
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
