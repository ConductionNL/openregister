<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Which files an OOXML reader takes, directly: its own MIME types in any
 * case, and its extensions only when the MIME type says nothing.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\OoxmlFormatFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OoxmlFormatFilterTest extends TestCase
{
    private const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function files(): array
    {
        return [
            'its MIME type'                     => [self::PPTX, 'deck.bin', true],
            'its MIME type in capitals'         => [strtoupper(self::PPTX), 'deck', true],
            'octet-stream with its extension'   => ['application/octet-stream', 'deck.PPTX', true],
            'zip with its extension'            => ['application/zip', 'deck.pptx', true],
            'x-zip with its extension'          => ['application/x-zip-compressed', 'deck.pptx', true],
            'no MIME type with its extension'   => ['', 'deck.pptx', true],
            'octet-stream, another extension'   => ['application/octet-stream', 'deck.docx', false],
            'another MIME type, its extension'  => ['application/pdf', 'deck.pptx', false],
            'no MIME type, no extension'        => ['', 'deck', false],
        ];
    }

    /**
     * Each file is taken or not.
     *
     * @param string $mimeType The MIME type.
     * @param string $fileName The file name.
     * @param bool   $accepted Whether the reader takes it.
     *
     * @return void
     */
    #[DataProvider('files')]
    public function testItTakesItsOwnFilesOnly(string $mimeType, string $fileName, bool $accepted): void
    {
        $filter = new OoxmlFormatFilter([self::PPTX], ['pptx']);

        self::assertSame($accepted, $filter->accepts($mimeType, $fileName));
    }
}
