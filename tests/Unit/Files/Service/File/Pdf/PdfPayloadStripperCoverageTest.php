<?php

/**
 * PdfPayloadStripperCoverageTest
 *
 * Malformed and indirect structures for
 * {@see \OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper}: a name
 * dictionary held in its own object, a JavaScript name tree split over kids,
 * a name dictionary that points nowhere or at a non-dictionary, and a trailer
 * whose catalog is missing. Each PDF is built in-test from object bodies and
 * loaded with SAPP.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfReachableSerialiser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Active content is found through indirection, and broken structure is skipped, not fatal.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPayloadStripper::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfValueReader::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfAnnotationStripper::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfEmbeddedFileStripper::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfReachableSerialiser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStripPass::class)]
final class PdfPayloadStripperCoverageTest extends TestCase {

	private const PAGES = [
		2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
		3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 10 10 ] >>',
	];

	public function testAnIndirectNameTreeWithKidsIsStrippedAndCounted(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /Names 7 0 R >>',
				5 => '<< /S /JavaScript /JS (app.alert\(1\)) >>',
				7 => '<< /JavaScript 8 0 R /Dests << >> >>',
				// Kid 11 does not exist: it is skipped, not fatal.
				8 => '<< /Kids [ 9 0 R 10 0 R 11 0 R ] >>',
				9 => '<< /Names [ (een) 5 0 R ] >>',
				10 => '<< /Names [ (twee) 5 0 R (drie) 5 0 R ] >>',
			] + self::PAGES
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(3, $counts['javascriptRemoved'], 'the names in the kids of the tree were not counted');
		$names = (string) $doc->get_object(7)->get_value();
		$this->assertStringNotContainsString('JavaScript', $names, 'the indirect name dictionary was not written back');
		$this->assertStringContainsString('Dests', $names);

		$out = (new PdfReachableSerialiser())->serialise($doc);
		$this->assertStringNotContainsString('app.alert', $out);
	}

	public function testANameDictionaryThatPointsNowhereIsSkipped(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /OpenAction 3 0 R /Names 42 0 R >>',
			] + self::PAGES
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(1, $counts['openActionsRemoved'], 'the catalog was not stripped past a dangling /Names');
		$this->assertSame(0, $counts['javascriptRemoved']);
		$this->assertSame(0, $counts['embeddedFilesRemoved']);
	}

	public function testANameDictionaryThatIsNotADictionaryIsSkipped(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /Names 7 0 R /AA << /WC 3 0 R >> >>',
				7 => '[ /JavaScript 8 0 R ]',
				8 => '<< /Names [ (een) 3 0 R ] >>',
			] + self::PAGES
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(1, $counts['additionalActionsRemoved']);
		$this->assertSame(0, $counts['javascriptRemoved'], 'an array was read as a name dictionary');
	}

	public function testADirectNonDictionaryNamesValueIsSkipped(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /Names 5 /OpenAction 3 0 R >>',
			] + self::PAGES
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(1, $counts['openActionsRemoved']);
		$this->assertSame(0, $counts['javascriptRemoved']);
	}

	public function testATrailerWhoseCatalogIsMissingStripsNoCatalog(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /OpenAction 3 0 R >>',
			] + self::PAGES,
			'/Root 99 0 R'
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(0, $counts['openActionsRemoved'], 'a catalog was found where the trailer points at nothing');
		$this->assertStringContainsString('OpenAction', (string) $doc->get_object(1)->get_value());
	}

	public function testATrailerWithoutRootStripsNoCatalog(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /OpenAction 3 0 R >>',
			] + self::PAGES,
			''
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(0, $counts['openActionsRemoved']);
	}

	public function testATrailerRootThatIsNotAReferenceStripsNoCatalog(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /OpenAction 3 0 R >>',
			] + self::PAGES,
			'/Root /Catalog'
		);

		$counts = (new PdfPayloadStripper())->strip($doc, false);

		$this->assertSame(0, $counts['openActionsRemoved']);
	}

	public function testAKeptAttachmentWithoutAFileNameIsNamedByItsKey(): void {
		$doc = self::load(
			[
				1 => '<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [ (bron.xml) 5 0 R ] >> >> /AF [ 5 0 R ] >>',
				5 => '<< /Type /Filespec /AFRelationship /Source >>',
			] + self::PAGES
		);

		$counts = (new PdfPayloadStripper())->strip($doc, true);

		$this->assertSame([['name' => 'bron.xml', 'relationship' => 'Source']], $counts['preservedAttachments']);
		$this->assertSame(0, $counts['embeddedFilesRemoved']);
	}

	/**
	 * Build and load a PDF from object bodies.
	 *
	 * @param array<int, string> $objects Object bodies by number.
	 * @param string             $root    The trailer's /Root entry.
	 *
	 * @return PDFDoc
	 */
	private static function load(array $objects, string $root = '/Root 1 0 R'): PDFDoc {
		ksort($objects);
		$pdf     = "%PDF-1.6\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$maxOid    = max(array_keys($objects));
		$xrefStart = strlen($pdf);
		$pdf      .= "xref\n0 " . ($maxOid + 1) . "\n0000000000 65535 f \n";
		for ($oid = 1; $oid <= $maxOid; $oid++) {
			if (isset($offsets[$oid]) === false) {
				$pdf .= "0000000000 65535 f \n";
				continue;
			}

			$pdf .= sprintf("%010d 00000 n \n", $offsets[$oid]);
		}

		$pdf .= "trailer\n<< /Size " . ($maxOid + 1) . ' ' . $root . " >>\nstartxref\n" . $xrefStart . "\n%%EOF\n";

		$doc = PDFDoc::from_string($pdf);
		self::assertNotFalse($doc);

		return $doc;
	}//end load()
}//end class
