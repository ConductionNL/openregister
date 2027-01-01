<?php

/**
 * PlaceholderLookupTest
 *
 * The per-run lookups behind an anonymisation's placeholders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator;
use OCA\OpenRegister\Files\Service\File\PlaceholderLookup;
use OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows::class)]
class PlaceholderLookupTest extends TestCase
{
    private function lookup(array $skipped=[], array $rows=[], array $grounds=[], array $forms=[]): PlaceholderLookup
    {
        return new PlaceholderLookup(
            skippedValues: $skipped,
            stored: new PlaceholderStoredRows(entityRows: $rows, grounds: $grounds),
            translator: PlaceholderIdTranslator::perDocument(),
            maskForms: $forms,
        );
    }

    public function testASkippedValueIsKeptAndAnyOtherIsNot(): void
    {
        $lookup = $this->lookup(skipped: ['Jane Doe']);

        $this->assertTrue($lookup->isSkipped('Jane Doe'));
        $this->assertFalse($lookup->isSkipped('John Doe'));
    }

    public function testSkippingComparesStrictlySoANumberDoesNotMatchItsText(): void
    {
        $lookup = $this->lookup(skipped: ['123']);

        $this->assertTrue($lookup->isSkipped('123'));
        $this->assertFalse($lookup->isSkipped(123));
        $this->assertFalse($lookup->isSkipped(null));
    }

    public function testRowForReturnsTheStoredRowOrNull(): void
    {
        $lookup = $this->lookup(rows: ['Jane' => ['id' => 4, 'type' => 'PERSON']]);

        $this->assertSame(['id' => 4, 'type' => 'PERSON'], $lookup->rowFor('Jane'));
        $this->assertNull($lookup->rowFor('Unknown'));
    }

    public function testGroundsAreLookedUpByTheTrimmedValueInStoredOrder(): void
    {
        $lookup = $this->lookup(grounds: ['Jane' => ['5.1.2e', '5.1.1c']]);

        $this->assertSame(['5.1.2e', '5.1.1c'], $lookup->groundsFor('Jane'));
        $this->assertSame(['5.1.2e', '5.1.1c'], $lookup->groundsFor('  Jane '));
        $this->assertSame([], $lookup->groundsFor('Other'));
    }

    public function testMaskFormIsPerEntityTypeAndNullForThePlaceholder(): void
    {
        $lookup = $this->lookup(forms: ['IBAN' => ['form' => 'last', 'n' => 4]]);

        $this->assertSame(['form' => 'last', 'n' => 4], $lookup->maskFormFor('IBAN'));
        $this->assertNull($lookup->maskFormFor('PERSON'));
        $this->assertNull($this->lookup()->maskFormFor('IBAN'));
    }

    public function testTheTranslatorIsHandedThroughUnchanged(): void
    {
        $lookup = $this->lookup();

        $this->assertSame(1, $lookup->translator->translate(900));
        $this->assertSame(2, $lookup->translator->translate(17));
        $this->assertSame(1, $lookup->translator->translate(900));
    }
}
