<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A reclassification request read from its body: the category is a trimmed
 * non-empty string or none, the reason is trimmed text, and only null or a
 * string counts as a category at all.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalReclassification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ArchivalReclassificationTest extends TestCase
{
    public static function categories(): array
    {
        return [
            'a category is trimmed' => ['  B1  ', 'B1'],
            'blank is none'         => ['   ', null],
            'empty is none'         => ['', null],
            'null is none'          => [null, null],
            'a number is none'      => [5, null],
            'an array is none'      => [['B1'], null],
        ];
    }

    #[DataProvider('categories')]
    public function testCategory(mixed $classification, ?string $expected): void
    {
        self::assertSame($expected, (new ArchivalReclassification(classification: $classification, reason: null))->category());
    }

    public function testTheReasonIsTrimmedAndAMissingOneIsEmpty(): void
    {
        self::assertSame('wrong list', (new ArchivalReclassification(classification: 'B1', reason: "  wrong list\n"))->reasonText());
        self::assertSame('', (new ArchivalReclassification(classification: 'B1', reason: null))->reasonText());
    }

    public function testOnlyNullOrAStringIsACategory(): void
    {
        self::assertTrue((new ArchivalReclassification(classification: null, reason: null))->isCategoryOrNull());
        self::assertTrue((new ArchivalReclassification(classification: '', reason: null))->isCategoryOrNull());
        self::assertFalse((new ArchivalReclassification(classification: 5, reason: null))->isCategoryOrNull());
        self::assertFalse((new ArchivalReclassification(classification: ['B1'], reason: null))->isCategoryOrNull());
    }
}
