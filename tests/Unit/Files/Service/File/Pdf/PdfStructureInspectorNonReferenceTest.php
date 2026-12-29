<?php

/**
 * PdfStructureInspector: a catalog whose /StructTreeRoot or /MarkInfo is
 * neither a dictionary nor a reference (a bare name or number) does not make
 * the document tagged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use PHPUnit\Framework\Attributes\CoversClass;
use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector::class)]
class PdfStructureInspectorNonReferenceTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if (class_exists(PDFDoc::class) === false) {
			$this->markTestSkipped('ddn/sapp (PDFDoc) is not installed in this environment.');
		}

	}//end setUp()

	/**
	 * A one-page PDF whose catalog carries the given extra entries.
	 *
	 * @param string $catalogExtra Extra catalog entries.
	 *
	 * @return PDFDoc The parsed document.
	 */
	private static function doc(string $catalogExtra): PDFDoc {
		$objects = [
			1 => '<< /Type /Catalog /Pages 2 0 R ' . $catalogExtra . ' >>',
			2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
			3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 612 792 ] >>',
		];
		$out     = "%PDF-1.7\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($out);
			$out          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref = strlen($out);
		$out .= "xref\n0 4\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$out .= sprintf("%010d 00000 n \n", $offset);
		}

		$out .= "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		$doc  = PDFDoc::from_string(buffer: $out);
		self::assertInstanceOf(PDFDoc::class, $doc);

		return $doc;

	}//end doc()

	public function testANameInPlaceOfTheStructureTreeIsNotTagged(): void {
		$this->assertFalse((new PdfStructureInspector())->isTagged(doc: self::doc('/StructTreeRoot /Geen /MarkInfo 7')));

	}//end testANameInPlaceOfTheStructureTreeIsNotTagged()

	public function testADirectMarkInfoStillCounts(): void {
		$this->assertTrue((new PdfStructureInspector())->isTagged(doc: self::doc('/StructTreeRoot /Geen /MarkInfo << /Marked true >>')));

	}//end testADirectMarkInfoStillCounts()
}//end class
