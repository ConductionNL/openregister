<?php

/**
 * ExtractedText: a needle is looked for in the raw or the normalised text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Files\Service\File\Pdf\ExtractedText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExtractedText::class)]
final class ExtractedTextTest extends TestCase {

	public function testWithoutANormalisedNeedleTheRawTextIsSearched(): void {
		$text = new ExtractedText(raw: '(BSN) Tj 123', normalised: 'bsn 123');

		$this->assertTrue($text->holds('(BSN)', null));
		$this->assertFalse($text->holds('bsn', null), 'the raw text is case-sensitive');
	}

	public function testANormalisedNeedleIsSearchedInTheNormalisedText(): void {
		$text = new ExtractedText(raw: 'raw', normalised: 'jan jansen woont hier');

		$this->assertTrue($text->holds('x', ' jan jansen '));
		$this->assertFalse($text->holds('x', 'piet'));
	}

	public function testABlankNormalisedNeedleHoldsNothing(): void {
		$this->assertFalse((new ExtractedText(raw: 'anything', normalised: 'anything'))->holds('anything', '   '));
	}
}
