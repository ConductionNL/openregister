<?php

/**
 * Unit tests for the mapping between an original's file name and its anonymised copy's.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName
 */
class AnonymisedCopyNameTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function namePairs(): array
    {
        return [
            'with extension'      => ['besluit.pdf', 'besluit_anonymized.pdf'],
            'without extension'   => ['besluit', 'besluit_anonymized'],
            'several dots'        => ['besluit.v2.pdf', 'besluit.v2_anonymized.pdf'],
            'suffix inside name'  => ['a_anonymized_b.pdf', 'a_anonymized_b_anonymized.pdf'],
        ];
    }

    #[DataProvider('namePairs')]
    public function testCopyNameForAddsTheSuffixBeforeTheExtension(string $original, string $copy): void
    {
        $this->assertSame($copy, AnonymisedCopyName::copyNameFor($original));
    }

    #[DataProvider('namePairs')]
    public function testOriginalNameForReversesCopyNameFor(string $original, string $copy): void
    {
        $this->assertSame($original, AnonymisedCopyName::originalNameFor($copy));
        $this->assertTrue(AnonymisedCopyName::isCopy($copy));
    }

    public function testAnOriginalIsNotACopy(): void
    {
        $this->assertNull(AnonymisedCopyName::originalNameFor('besluit.pdf'));
        $this->assertFalse(AnonymisedCopyName::isCopy('besluit.pdf'));
    }

    public function testTheSuffixAloneNamesNoOriginal(): void
    {
        $this->assertNull(AnonymisedCopyName::originalNameFor('_anonymized.pdf'));
        $this->assertFalse(AnonymisedCopyName::isCopy('_anonymized'));
    }

    public function testASuffixBeforeTheExtensionOnlyCountsAtTheEndOfTheBaseName(): void
    {
        $this->assertFalse(AnonymisedCopyName::isCopy('besluit_anonymized_final.pdf'));
        $this->assertFalse(AnonymisedCopyName::isCopy('besluit.pdf_anonymized'));
    }
}
