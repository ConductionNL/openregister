<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SearchReferenceText;
use PHPUnit\Framework\TestCase;

/**
 * SearchReferenceText reads a register or schema reference given as an id or a slug.
 */
final class SearchReferenceTextTest extends TestCase {

	public function testTheTextIsTrimmed(): void {
		$this->assertSame('cases', (new SearchReferenceText(reference: '  cases '))->text);
		$this->assertSame('12', (new SearchReferenceText(reference: 12))->text);
	}//end testTheTextIsTrimmed()

	public function testBlankOnlyWhenNothingIsLeftAfterTrimming(): void {
		$this->assertTrue((new SearchReferenceText(reference: '   '))->isBlank());
		$this->assertFalse((new SearchReferenceText(reference: '0'))->isBlank());
	}//end testBlankOnlyWhenNothingIsLeftAfterTrimming()

	public function testAPositiveWholeNumberIsAnId(): void {
		$this->assertSame(12, (new SearchReferenceText(reference: ' 12 '))->positiveId());
		$this->assertSame(5, (new SearchReferenceText(reference: 5))->positiveId());
	}//end testAPositiveWholeNumberIsAnId()

	public function testZeroNegativeDecimalsAndSlugsAreNoId(): void {
		foreach (['0', '-3', '1.5', 'cases', '12a', ''] as $reference) {
			$this->assertNull((new SearchReferenceText(reference: $reference))->positiveId(), $reference);
		}
	}//end testZeroNegativeDecimalsAndSlugsAreNoId()
}//end class
