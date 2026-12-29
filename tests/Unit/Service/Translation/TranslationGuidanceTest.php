<?php

/**
 * A translation has guidance when a glossary term matched or a style guide is set.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Translation;

use OCA\OpenRegister\Service\Translation\TranslationGuidance;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TranslationGuidance.
 */
final class TranslationGuidanceTest extends TestCase {

	public function testNoTermsAndNoStyleGuideIsEmpty(): void {
		$this->assertTrue(condition: (new TranslationGuidance(entries: [], style: null))->isEmpty());
	}

	public function testAMatchedTermIsGuidance(): void {
		$guidance = new TranslationGuidance(entries: [['term' => 'zaak', 'translation' => 'case']], style: null);

		$this->assertFalse(condition: $guidance->isEmpty());
	}

	public function testAStyleGuideAloneIsGuidance(): void {
		$guidance = new TranslationGuidance(entries: [], style: ['formality' => 'formal', 'instructions' => '']);

		$this->assertFalse(condition: $guidance->isEmpty());
	}
}
