<?php

/**
 * Direct tests of TranslationOutcome: whether a translation kept its glossary, and the draft reason.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Translation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Translation;

use OCA\OpenRegister\Service\Translation\TranslationOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Translation\TranslationOutcome::class)]
class TranslationOutcomeTest extends TestCase {

	/**
	 * No missing term: the glossary was kept and there is no draft reason.
	 *
	 * @return void
	 */
	public function testNothingMissingKeepsTheGlossary(): void {
		$outcome = new TranslationOutcome(text: 'Besluit op bezwaar');

		$this->assertTrue($outcome->keptTheGlossary());
		$this->assertSame('', $outcome->reason());
	}

	/**
	 * Missing terms: not kept, and the reason names each term in order.
	 *
	 * @return void
	 */
	public function testMissingTermsAreNamedInTheReason(): void {
		$outcome = new TranslationOutcome(text: 'Decision on objection', missingTerms: ['bezwaar', 'zaaktype']);

		$this->assertFalse($outcome->keptTheGlossary());
		$this->assertSame('glossary-terms-missing: bezwaar, zaaktype', $outcome->reason());

		$one = new TranslationOutcome(text: 'x', missingTerms: ['bezwaar']);
		$this->assertSame('glossary-terms-missing: bezwaar', $one->reason());
	}
}
