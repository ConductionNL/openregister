<?php

/**
 * A DOCX body paragraph and an ODT paragraph come out of the Word extractor as text.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/text-extraction-word/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\WordTextReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage::class)]
final class WordExtractorBodyTextTest extends TestCase {

	/**
	 * The DOCX mime type.
	 *
	 * @var string
	 */
	private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

	/**
	 * The ODT mime type.
	 *
	 * @var string
	 */
	private const ODT = 'application/vnd.oasis.opendocument.text';

	/**
	 * Zip the given parts into package bytes.
	 *
	 * @param array<string, string> $parts The part contents by path.
	 *
	 * @return string The package bytes.
	 */
	private function package(array $parts): string {
		$path = tempnam(directory: sys_get_temp_dir(), prefix: 'wordtest');
		$zip  = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		foreach ($parts as $name => $content) {
			$zip->addFromString(name: $name, content: $content);
		}

		$zip->close();
		$bytes = (string)file_get_contents(filename: $path);
		unlink(filename: $path);

		return $bytes;
	}//end package()

	/**
	 * A file with a mime type, a name and content.
	 *
	 * @param string $mime  The mime type.
	 * @param string $name  The file name.
	 * @param string $bytes The content.
	 *
	 * @return File The file.
	 */
	private function file(string $mime, string $name, string $bytes): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn(7);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getName')->willReturn($name);
		$file->method('getContent')->willReturn($bytes);

		return $file;
	}//end file()

	/**
	 * An ODT with a paragraph "Hallo wereld" gives that text.
	 *
	 * @return void
	 */
	public function testAnOdtParagraphIsExtracted(): void {
		$odt = $this->package(parts: [
			'content.xml' => '<?xml version="1.0"?>'
				. '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
				. ' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0">'
				. '<office:body><office:text><text:p>Hallo wereld</text:p></office:text></office:body>'
				. '</office:document-content>',
		]);

		$text = (new WordExtractor(logger: new NullLogger()))->extract(file: $this->file(mime: self::ODT, name: 'brief.odt', bytes: $odt));

		$this->assertStringContainsString(needle: 'Hallo wereld', haystack: (string)$text);
	}//end testAnOdtParagraphIsExtracted()

	/**
	 * A DOCX with a plain body paragraph "Onderwerp: Besluit" gives that text.
	 *
	 * @return void
	 */
	public function testADocxBodyParagraphIsExtracted(): void {
		$ns   = 'http://schemas.openxmlformats.org/package/2006/relationships';
		$docx = $this->package(parts: [
			'[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
				. '<Default Extension="xml" ContentType="application/xml"/></Types>',
			'_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="' . $ns . '">'
				. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"'
				. ' Target="word/document.xml"/></Relationships>',
			'word/document.xml' => '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
				. '<w:body><w:p><w:r><w:t>Onderwerp: Besluit</w:t></w:r></w:p></w:body></w:document>',
		]);

		$text = (new WordExtractor(logger: new NullLogger()))->extract(file: $this->file(mime: self::DOCX, name: 'besluit.docx', bytes: $docx));

		$this->assertStringContainsString(needle: 'Onderwerp: Besluit', haystack: (string)$text);
	}//end testADocxBodyParagraphIsExtracted()
}//end class
