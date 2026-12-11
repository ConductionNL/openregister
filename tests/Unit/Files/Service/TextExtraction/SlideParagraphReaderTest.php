<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reading the paragraphs of a slide text body, directly.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Files\Service\TextExtraction\SlideParagraphReader;
use PHPUnit\Framework\TestCase;

class SlideParagraphReaderTest extends TestCase
{
    private function body(string $inner): DOMElement
    {
        $dom = new DOMDocument();
        $dom->loadXML(
            '<p:txBody xmlns:p="urn:p" xmlns:a="urn:a">'.$inner.'</p:txBody>'
        );

        return $dom->documentElement;
    }

    public function testNoBodyIsNoParagraphs(): void
    {
        self::assertSame([], (new SlideParagraphReader())->read(null));
    }

    public function testRunsJoinAndBreaksBecomeSpaces(): void
    {
        $body = $this->body(
            '<a:p><a:r><a:t>Besluit</a:t></a:r><a:r><a:t>vorming</a:t></a:r><a:br/><a:r><a:t>  2026 </a:t></a:r></a:p>'
            .'<a:p><a:r><a:t>Tweede</a:t></a:r></a:p>'
        );

        self::assertSame(['Besluitvorming 2026', 'Tweede'], (new SlideParagraphReader())->read($body));
    }

    public function testEmptyParagraphsAndNonParagraphChildrenAreSkipped(): void
    {
        $body = $this->body(
            '<a:bodyPr/><a:p><a:r><a:t>   </a:t></a:r></a:p><a:p/>'
            .'<a:lstStyle><a:p><a:r><a:t>nested</a:t></a:r></a:p></a:lstStyle><a:p><a:r><a:t>Echt</a:t></a:r></a:p>'
        );

        self::assertSame(['Echt'], (new SlideParagraphReader())->read($body));
    }
}
