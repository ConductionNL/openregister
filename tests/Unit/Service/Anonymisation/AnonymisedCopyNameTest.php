<?php

/**
 * Direct test of the stateless anonymised copy file names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins AnonymisedCopyName and that OriginalCustodyService answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AnonymisedCopyNameTest extends TestCase {

	/**
	 * Copy and original names map onto each other, with and without an extension.
	 *
	 * @return void
	 */
	public function testNamesMapBothWays(): void {
		$this->assertSame('_anonymized', AnonymisedCopyName::SUFFIX);
		$this->assertSame(AnonymisedCopyName::SUFFIX, OriginalCustodyService::COPY_SUFFIX);
		$this->assertSame('besluit_anonymized.pdf', AnonymisedCopyName::copyNameFor(originalName: 'besluit.pdf'));
		$this->assertSame('notities_anonymized', AnonymisedCopyName::copyNameFor(originalName: 'notities'));
		$this->assertSame('besluit.pdf', AnonymisedCopyName::originalNameFor(copyName: 'besluit_anonymized.pdf'));
		$this->assertSame('notities', AnonymisedCopyName::originalNameFor(copyName: 'notities_anonymized'));
		$this->assertSame('a.b.pdf', AnonymisedCopyName::originalNameFor(copyName: AnonymisedCopyName::copyNameFor(originalName: 'a.b.pdf')));
	}//end testNamesMapBothWays()

	/**
	 * Only a name ending in the suffix, with something before it, is a copy.
	 *
	 * @return void
	 */
	public function testOnlyASuffixedNameIsACopy(): void {
		$this->assertTrue(AnonymisedCopyName::isCopy(name: 'besluit_anonymized.pdf'));
		$this->assertFalse(AnonymisedCopyName::isCopy(name: 'besluit.pdf'));
		$this->assertFalse(AnonymisedCopyName::isCopy(name: '_anonymized.pdf'));
		$this->assertFalse(AnonymisedCopyName::isCopy(name: 'besluit_anonymized_v2.pdf'));
		$this->assertNull(AnonymisedCopyName::originalNameFor(copyName: 'besluit.pdf'));
		$this->assertTrue(OriginalCustodyService::isCopy(name: 'x_anonymized.docx'));
		$this->assertSame('x.docx', OriginalCustodyService::originalNameFor(copyName: 'x_anonymized.docx'));
		$this->assertSame('x_anonymized.docx', OriginalCustodyService::copyNameFor(originalName: 'x.docx'));
	}//end testOnlyASuffixedNameIsACopy()

	/**
	 * Several dots and a suffix inside the name keep their place; only the end counts.
	 *
	 * @return void
	 */
	public function testDotsAndInnerSuffixesKeepTheirPlace(): void {
		$this->assertSame('besluit.v2_anonymized.pdf', AnonymisedCopyName::copyNameFor(originalName: 'besluit.v2.pdf'));
		$this->assertSame('a_anonymized_b_anonymized.pdf', AnonymisedCopyName::copyNameFor(originalName: 'a_anonymized_b.pdf'));
		$this->assertSame('a_anonymized_b.pdf', AnonymisedCopyName::originalNameFor(copyName: 'a_anonymized_b_anonymized.pdf'));
		$this->assertFalse(AnonymisedCopyName::isCopy(name: 'besluit.pdf_anonymized'));
		$this->assertFalse(AnonymisedCopyName::isCopy(name: '_anonymized'));
		$this->assertSame('besluit', AnonymisedCopyName::originalNameFor(copyName: 'besluit_anonymized'));
	}//end testDotsAndInnerSuffixesKeepTheirPlace()
}//end class
