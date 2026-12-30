<?php

/**
 * The regions a redaction verifier searches in a PDF, one per leak route:
 * the text (inflated, lower case), embedded previews, XMP, document
 * properties, earlier revisions, annotations and form fields, attachments.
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
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\RedactionLeakRoute;
use OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * RedactionPdfRouteReader::regions.
 */
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RedactionPdfRouteReaderTest extends TestCase {

	public function testBytesThatAreNotAPdfHaveNoRegions(): void {
		$reader = new RedactionPdfRouteReader();

		$this->assertNull($reader->regions('PK' . "\x03\x04" . 'word/document.xml'));
		$this->assertNull($reader->regions(''));
	}//end testBytesThatAreNotAPdfHaveNoRegions()

	public function testLeadingBomAndWhitespaceStillReadAsAPdf(): void {
		$regions = (new RedactionPdfRouteReader())->regions("\xEF\xBB\xBF \r\n%PDF-1.7\n%%EOF");

		$this->assertNotNull($regions);
		$this->assertEqualsCanonicalizing(RedactionLeakRoute::ALL, array_keys($regions));
	}//end testLeadingBomAndWhitespaceStillReadAsAPdf()

	public function testEachRouteGetsItsPartOfTheDocument(): void {
		$pdf = "%PDF-1.7\n"
			. "1 0 obj << /Type /Catalog /Thumb 2 0 R >> endobj\n"
			. "2 0 obj << /Subtype /Image PREVIEW-JAN >> endobj\n"
			. "3 0 obj << /Author (Jan Jansen) >> endobj\n"
			. "4 0 obj << /Type /Annot /Contents (NOTE-JAN) >> endobj\n"
			. "5 0 obj << /Type /EmbeddedFile ATTACH-JAN >> endobj\n"
			. "<x:xmpmeta><dc:creator>XMP-JAN</dc:creator></x:xmpmeta>\n"
			. "trailer << /Info 3 0 R >>\n%%EOF\n"
			. "6 0 obj << NEWER >> endobj\n%%EOF";

		$regions = (new RedactionPdfRouteReader())->regions($pdf);

		$this->assertSame(strtolower($pdf), $regions[RedactionLeakRoute::TEXT_UNDER_MARK]);
		$this->assertStringContainsString('preview-jan', $regions[RedactionLeakRoute::EMBEDDED_PREVIEW]);
		$this->assertStringNotContainsString('jan jansen', $regions[RedactionLeakRoute::EMBEDDED_PREVIEW]);
		$this->assertSame("<x:xmpmeta><dc:creator>xmp-jan</dc:creator></x:xmpmeta>\n", $regions[RedactionLeakRoute::XMP]);
		$this->assertStringContainsString('jan jansen', $regions[RedactionLeakRoute::EXIF]);
		$this->assertStringContainsString('note-jan', $regions[RedactionLeakRoute::ANNOTATIONS_AND_FIELDS]);
		$this->assertStringNotContainsString('attach-jan', $regions[RedactionLeakRoute::ANNOTATIONS_AND_FIELDS]);
		$this->assertStringContainsString('attach-jan', $regions[RedactionLeakRoute::EMBEDDED_ATTACHMENT]);
		$this->assertSame(substr(strtolower($pdf), 0, -strlen('%%EOF')), $regions[RedactionLeakRoute::INCREMENTAL_UPDATE]);
	}//end testEachRouteGetsItsPartOfTheDocument()

	public function testASingleRevisionHasNoEarlierRevision(): void {
		$regions = (new RedactionPdfRouteReader())->regions("%PDF-1.7\n1 0 obj << >> endobj\n%%EOF");

		$this->assertSame('', $regions[RedactionLeakRoute::INCREMENTAL_UPDATE]);
	}//end testASingleRevisionHasNoEarlierRevision()

	public function testAFlateStreamIsReadInflated(): void {
		$pdf     = "%PDF-1.7\n1 0 obj << /Filter /FlateDecode >> stream\n" . gzcompress('BT (Geheim Jan) Tj ET') . "\nendstream endobj\n%%EOF";
		$regions = (new RedactionPdfRouteReader())->regions($pdf);

		$this->assertStringContainsString('(geheim jan)', $regions[RedactionLeakRoute::TEXT_UNDER_MARK]);
	}//end testAFlateStreamIsReadInflated()

	public function testAStreamThatIsNotFlateIsLeftAsItIs(): void {
		$pdf     = "%PDF-1.7\n1 0 obj << >> stream\nPLAIN TEXT\nendstream endobj\n%%EOF";
		$regions = (new RedactionPdfRouteReader())->regions($pdf);

		$this->assertStringContainsString("stream\nplain text\nendstream", $regions[RedactionLeakRoute::TEXT_UNDER_MARK]);
	}//end testAStreamThatIsNotFlateIsLeftAsItIs()

	public function testAnUnterminatedXmpPacketIsReadToTheEndOfTheDocument(): void {
		$regions = (new RedactionPdfRouteReader())->regions("%PDF-1.7\n<x:xmpmeta>Jan Jansen\n%%EOF");

		$this->assertSame("<x:xmpmeta>jan jansen\n%%eof", $regions[RedactionLeakRoute::XMP]);
	}//end testAnUnterminatedXmpPacketIsReadToTheEndOfTheDocument()
}//end class
