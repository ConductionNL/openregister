<?php

/**
 * The pattern definitions RegexEntityDetector reads from regex-entity-patterns.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityVocabulary;
use OCA\OpenRegister\Files\Service\TextExtraction\RegexEntityDetector;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude refactor: the patterns moved out of RegexEntityDetector unchanged, no capability of their own
 */
final class RegexEntityPatternsFileTest extends TestCase {
	public function testTheFileHoldsThePatternsTheDetectorUsedToDeclare(): void {
		$expected = [
			[
				'type' => EntityVocabulary::ENTITY_TYPE_EMAIL,
				'pattern' => '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Z|a-z]{2,}\b/',
				'category' => EntityVocabulary::CATEGORY_PERSONAL_DATA,
				'confidence' => 0.9,
			],
			[
				'type' => EntityVocabulary::ENTITY_TYPE_PHONE,
				'pattern' => '/(?<![\w+])(?:'
					.'(?:\+|00)[1-9]\d{0,2}(?:[\s.-]?\(0\))?(?:[\s.-]?\d){6,12}'
					.'|0(?:[\s.-]?\d){9}'
					.'|\(?\d{3}\)?[-.\s]\d{3}[-.\s]\d{4}'
					.')(?!\w)/',
				'category' => EntityVocabulary::CATEGORY_PERSONAL_DATA,
				'confidence' => 0.7,
			],
			[
				'type' => EntityVocabulary::ENTITY_TYPE_IBAN,
				'pattern' => '/[A-Z]{2}\d{2}[A-Z0-9]{4}\d{7}([A-Z0-9]?){0,16}/',
				'category' => EntityVocabulary::CATEGORY_SENSITIVE_PII,
				'confidence' => 0.8,
			],
		];

		$this->assertSame($expected, (new RegexEntityDetector())->patterns());
	}

	public function testEveryPatternCompiles(): void {
		foreach ((new RegexEntityDetector())->patterns() as $definition) {
			$this->assertNotFalse(@preg_match($definition['pattern'], ''), $definition['type'] . ' does not compile');
		}
	}

	public function testTheConfidencesStayFloatsBetweenZeroAndOne(): void {
		foreach ((new RegexEntityDetector())->patterns() as $definition) {
			$this->assertIsFloat($definition['confidence']);
			$this->assertGreaterThan(0.0, $definition['confidence']);
			$this->assertLessThanOrEqual(1.0, $definition['confidence']);
		}
	}
}
