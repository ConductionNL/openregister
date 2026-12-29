<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One archive member's bytes become text through the extractor its MIME type
 * names: spreadsheet, plain text, PDF, word processor or e-mail, and nothing
 * for a type without an extractor.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveMemberReader;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class ArchiveMemberReaderTest extends TestCase
{
    /** @var PdfExtractor&MockObject */
    private PdfExtractor&MockObject $pdf;

    /** @var SpreadsheetExtractor&MockObject */
    private SpreadsheetExtractor&MockObject $spreadsheet;

    /** @var ArchiveMemberReader */
    private ArchiveMemberReader $reader;

    protected function setUp(): void
    {
        $this->pdf         = $this->createMock(PdfExtractor::class);
        $this->spreadsheet = $this->createMock(SpreadsheetExtractor::class);
        $this->reader      = new ArchiveMemberReader(
            pdf: $this->pdf,
            spreadsheet: $this->spreadsheet,
            eml: new EmlParser(logger: new NullLogger()),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function spreadsheetTypes(): array
    {
        return [
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'xls'  => ['application/vnd.ms-excel'],
            'ods'  => ['application/vnd.oasis.opendocument.spreadsheet'],
            'csv'  => ['text/csv'],
        ];
    }

    #[DataProvider('spreadsheetTypes')]
    public function testASpreadsheetMemberIsReadByTheSpreadsheetExtractor(string $mimeType): void
    {
        $this->spreadsheet->expects($this->once())
            ->method('readBytes')
            ->with('sheet-bytes')
            ->willReturn('cell text');
        $this->pdf->expects($this->never())->method('extractText');

        $this->assertSame('cell text', $this->reader->memberText('sheet-bytes', $mimeType));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plainTypes(): array
    {
        return [
            'text/plain'       => ['text/plain'],
            'text/html'        => ['text/html'],
            'application/json' => ['application/json'],
            'application/xml'  => ['application/xml'],
        ];
    }

    #[DataProvider('plainTypes')]
    public function testATextMemberIsItsOwnBytes(string $mimeType): void
    {
        $this->spreadsheet->expects($this->never())->method('readBytes');
        $this->pdf->expects($this->never())->method('extractText');

        $this->assertSame("line one\nline two", $this->reader->memberText("line one\nline two", $mimeType));
    }

    public function testAPdfMemberIsReadByThePdfExtractor(): void
    {
        $this->pdf->expects($this->once())
            ->method('extractText')
            ->with('%PDF-bytes')
            ->willReturn('pdf text');

        $this->assertSame('pdf text', $this->reader->memberText('%PDF-bytes', 'application/pdf'));
    }

    public function testADocxMemberIsReadAsAWordDocument(): void
    {
        $bytes = (string)file_get_contents(__DIR__ . '/../../../../Data/Word/word-structures.docx');

        $text = $this->reader->memberText($bytes, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $this->assertIsString($text);
        $this->assertStringContainsString('Maria Bakker', $text);
    }

    public function testAnOdtMemberIsReadAsAnOpenDocumentText(): void
    {
        $bytes = (string)file_get_contents(__DIR__ . '/../../../../Data/Word/word-structures.odt');

        $text = $this->reader->memberText($bytes, 'application/vnd.oasis.opendocument.text');

        $this->assertIsString($text);
        $this->assertStringContainsString('Maria Bakker', $text);
    }

    public function testAnEmailMemberIsFlattenedToItsHeadersAndBody(): void
    {
        $eml = "From: Ines Jansen <ines@example.org>\r\n"
            . "To: b@example.org\r\n"
            . "Subject: Zaak ZK-2026-0042\r\n"
            . "Content-Type: text/plain; charset=utf-8\r\n"
            . "\r\n"
            . "De bijlage volgt morgen.\r\n";

        $text = $this->reader->memberText($eml, 'message/rfc822');

        $this->assertIsString($text);
        $this->assertStringContainsString('Zaak ZK-2026-0042', $text);
        $this->assertStringContainsString('De bijlage volgt morgen.', $text);
    }

    public function testATypeWithoutAnExtractorGivesNull(): void
    {
        $this->spreadsheet->expects($this->never())->method('readBytes');
        $this->pdf->expects($this->never())->method('extractText');

        $this->assertNull($this->reader->memberText("\x89PNG", 'image/png'));
        $this->assertNull($this->reader->memberText('MZ', 'application/octet-stream'));
    }
}
