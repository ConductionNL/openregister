<?php

/**
 * RegexEntityDetectorTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityDetectionQuery;
use OCA\OpenRegister\Files\Service\TextExtraction\RegexEntityDetector;
use PHPUnit\Framework\TestCase;

/**
 * Tests the generic regex detection that EntityRecognitionHandler hands to RegexEntityDetector.
 */
class RegexEntityDetectorTest extends TestCase {

	/**
	 * An email address is found with its position and the pattern's confidence.
	 *
	 * @return void
	 */
	public function testFindsAnEmailWithItsPosition(): void {
		$text   = 'Mail jan@example.nl today';
		$result = array_values((new RegexEntityDetector())->detect(query: new EntityDetectionQuery(text: $text, entityTypes: null, confidenceThreshold: 0.0)));

		$emails = array_values(array_filter($result, fn ($e) => $e['value'] === 'jan@example.nl'));
		$this->assertCount(1, $emails);
		$this->assertSame(5, $emails[0]['position_start']);
		$this->assertSame(5 + strlen('jan@example.nl'), $emails[0]['position_end']);
		$this->assertSame(0.9, $emails[0]['confidence']);
	}//end testFindsAnEmailWithItsPosition()

	/**
	 * A threshold above every pattern's confidence leaves nothing.
	 *
	 * @return void
	 */
	public function testThresholdAbovePatternConfidenceDropsEverything(): void {
		$query = new EntityDetectionQuery(text: 'jan@example.nl', entityTypes: null, confidenceThreshold: 0.99);

		$this->assertSame([], (new RegexEntityDetector())->detect(query: $query));
	}//end testThresholdAbovePatternConfidenceDropsEverything()

	/**
	 * Plain text without personal data yields no entities, and the pattern list is the one detect() runs.
	 *
	 * @return void
	 */
	public function testPlainTextHasNoEntitiesAndPatternsAreListed(): void {
		$detector = new RegexEntityDetector();

		$this->assertSame([], $detector->detect(query: new EntityDetectionQuery(text: 'nothing to see here', entityTypes: null, confidenceThreshold: 0.0)));
		foreach ($detector->patterns() as $definition) {
			$this->assertArrayHasKey('pattern', $definition);
			$this->assertArrayHasKey('type', $definition);
			$this->assertArrayHasKey('confidence', $definition);
		}
	}//end testPlainTextHasNoEntitiesAndPatternsAreListed()

}//end class
