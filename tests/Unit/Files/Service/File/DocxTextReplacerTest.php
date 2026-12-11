<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Text replacement inside a real DOCX package: across split runs, in headers,
 * per paragraph only, leaving other parts alone, refusing what is not a
 * package or not well-formed.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\DocxTextReplacer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

class DocxTextReplacerTest extends TestCase
{
    private const W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';

    /**
     * The package under test.
     *
     * @var string
     */
    private string $path = '';

    protected function tearDown(): void
    {
        if ($this->path !== '' && file_exists($this->path) === true) {
            unlink($this->path);
        }
    }

    /**
     * Write a DOCX package with the given parts.
     *
     * @param array<string, string> $parts Part name to XML.
     *
     * @return string The package path.
     */
    private function docx(array $parts): string
    {
        $this->path = tempnam(sys_get_temp_dir(), 'docx');
        $zip        = new ZipArchive();
        $zip->open($this->path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, $xml);
        }

        $zip->close();

        return $this->path;
    }

    private function body(string $paragraphs): string
    {
        return '<?xml version="1.0"?><w:document '.self::W.'><w:body>'.$paragraphs.'</w:body></w:document>';
    }

    private function part(string $name): string
    {
        $zip = new ZipArchive();
        $zip->open($this->path);
        $xml = (string) $zip->getFromName($name);
        $zip->close();

        return $xml;
    }

    private function text(string $name): string
    {
        preg_match_all('#<w:t[^>]*>([^<]*)</w:t>#', $this->part($name), $matches);

        return implode('|', $matches[1]);
    }

    public function testAPlaceholderSplitOverRunsIsReplaced(): void
    {
        $path = $this->docx(['word/document.xml' => $this->body(
            '<w:p><w:r><w:t>Beste {{na</w:t></w:r><w:r><w:t>am}}, welkom</w:t></w:r></w:p>'
        )]);

        (new DocxTextReplacer())->replaceInFile($path, ['{{naam}}' => 'Ines']);

        self::assertStringContainsString('Beste Ines', str_replace('|', '', $this->text('word/document.xml')));
        self::assertStringNotContainsString('{{', $this->part('word/document.xml'));
    }

    public function testEveryOccurrenceAndHeadersAreReplaced(): void
    {
        $path = $this->docx([
            'word/document.xml' => $this->body('<w:p><w:r><w:t>X en X</w:t></w:r></w:p>'),
            'word/header1.xml'  => '<?xml version="1.0"?><w:hdr '.self::W.'><w:p><w:r><w:t>Kop X</w:t></w:r></w:p></w:hdr>',
        ]);

        (new DocxTextReplacer())->replaceInFile($path, ['X' => 'Y']);

        self::assertSame('Y en Y', $this->text('word/document.xml'));
        self::assertSame('Kop Y', $this->text('word/header1.xml'));
    }

    public function testAMatchDoesNotSpanTwoParagraphs(): void
    {
        $path = $this->docx(['word/document.xml' => $this->body(
            '<w:p><w:r><w:t>{{na</w:t></w:r></w:p><w:p><w:r><w:t>am}}</w:t></w:r></w:p>'
        )]);

        (new DocxTextReplacer())->replaceInFile($path, ['{{naam}}' => 'Ines']);

        self::assertSame('{{na|am}}', $this->text('word/document.xml'));
    }

    public function testOtherPartsAndAnEmptySearchAreLeftAlone(): void
    {
        $styles = '<?xml version="1.0"?><styles>X</styles>';
        $path   = $this->docx([
            'word/document.xml' => $this->body('<w:p><w:r><w:t>X</w:t></w:r></w:p>'),
            'word/styles.xml'   => $styles,
        ]);

        (new DocxTextReplacer())->replaceInFile($path, ['' => 'never', 'X' => 'Y']);

        self::assertSame($styles, $this->part('word/styles.xml'));
        self::assertSame('Y', $this->text('word/document.xml'));
    }

    public function testANonPackageIsRefused(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($this->path, 'not a zip');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not a readable DOCX package');
        (new DocxTextReplacer())->replaceInFile($this->path, ['a' => 'b']);
    }

    public function testADoctypeInAPartIsRefused(): void
    {
        $path = $this->docx(['word/document.xml' => '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e "boom">]><w:document '.self::W.'/>']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not well-formed XML');
        (new DocxTextReplacer())->replaceInFile($path, ['a' => 'b']);
    }

    public function testAnEmptyTextPartIsLeftAloneAndTheRestReplaced(): void
    {
        $path = $this->docx([
            'word/header1.xml'  => '',
            'word/document.xml' => $this->body('<w:p><w:r><w:t>Beste {{naam}}</w:t></w:r></w:p>'),
        ]);

        (new DocxTextReplacer())->replaceInFile($path, ['{{naam}}' => 'Jan']);

        $this->assertSame('', $this->part('word/header1.xml'));
        $this->assertSame('Beste Jan', $this->text('word/document.xml'));
    }
}
