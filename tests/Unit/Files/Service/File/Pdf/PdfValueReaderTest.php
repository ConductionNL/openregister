<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use ddn\sapp\PDFObject;
use ddn\sapp\pdfvalue\PDFValueObject;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfValueReader;
use PHPUnit\Framework\TestCase;

/**
 * Pins how PdfValueReader reads sapp values: references in strings and
 * reference values, names without their slash, text without parentheses,
 * direct and indirect dictionaries, the catalog, the pages and the pairs of
 * a name tree across its kids.
 */
final class PdfValueReaderTest extends TestCase {

	private PdfValueReader $reader;

	protected function setUp(): void {
		$this->reader = new PdfValueReader();
	}

	/**
	 * Assemble a classic-xref PDF from object bodies keyed by object id; object 1 is the root.
	 *
	 * @param array<int,string> $objects Object bodies.
	 */
	private static function doc(array $objects): PDFDoc {
		ksort($objects);
		$pdf     = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf          .= $oid." 0 obj\n".$body."\nendobj\n";
		}

		$maxOid    = max(array_keys($objects));
		$xrefStart = strlen($pdf);
		$pdf      .= "xref\n0 ".($maxOid + 1)."\n0000000000 65535 f \n";
		for ($oid = 1; $oid <= $maxOid; $oid++) {
			$pdf .= sprintf("%010d 00000 n \n", ($offsets[$oid] ?? 0));
		}

		$pdf .= "trailer\n<<\n  /Size ".($maxOid + 1)."\n  /Root 1 0 R\n>>\nstartxref\n".$xrefStart."\n%%EOF\n";
		$doc  = PDFDoc::from_string(buffer: $pdf);
		self::assertInstanceOf(PDFDoc::class, $doc);
		return $doc;
	}

	private static function valueOf(PDFDoc $doc, int $oid): mixed {
		$object = $doc->get_object($oid);
		self::assertInstanceOf(PDFObject::class, $object);
		return $object->get_value();
	}

	public function testReferencesAreReadFromAStringInOrder(): void {
		$this->assertSame([12, 3], $this->reader->references(value: '[ 12 0 R 3 5 R ]'));
		$this->assertSame([], $this->reader->references(value: '/Name (no refs)'));
	}

	public function testReferencesAreReadFromAReferenceValueAndNotFromOtherValues(): void {
		$doc  = self::doc(objects: [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '<< /Type /Pages /Kids [ ] /Count 0 >>', 3 => '<< /Ref 2 0 R /Refs [ 3 0 R 4 0 R ] /Count 7 >>', 4 => '<< >>']);
		$dict = self::valueOf(doc: $doc, oid: 3);

		$this->assertSame([2], $this->reader->references(value: $dict['Ref']));
		$this->assertSame([3, 4], $this->reader->references(value: $dict['Refs']));
		$this->assertSame([], $this->reader->references(value: $dict['Count']));
		$this->assertSame([], $this->reader->references(value: null));
		$this->assertSame([], $this->reader->references(value: 42));
	}

	public function testANameLosesItsSlashAndAbsentIsNull(): void {
		$doc  = self::doc(objects: [1 => '<< /Type /Catalog >>']);
		$dict = self::valueOf(doc: $doc, oid: 1);

		$this->assertSame('Catalog', $this->reader->name(value: $dict['Type']));
		$this->assertSame('Page', $this->reader->name(value: ' /Page '));
		$this->assertNull($this->reader->name(value: null));
		$this->assertNull($this->reader->name(value: false));
	}

	public function testTextIsTheStringValueOrTheLiteralWithoutParentheses(): void {
		$doc  = self::doc(objects: [1 => '<< /Type /Catalog /Title (Annual report) >>']);
		$dict = self::valueOf(doc: $doc, oid: 1);

		$this->assertSame('Annual report', $this->reader->text(value: $dict['Title']));
		$this->assertSame('plain', $this->reader->text(value: '(plain)'));
		$this->assertSame('7', $this->reader->text(value: 7));
	}

	public function testADirectDictionaryHasNoObject(): void {
		$doc  = self::doc(objects: [1 => '<< /Type /Catalog /Info << /Author (A) >> >>']);
		$dict = self::valueOf(doc: $doc, oid: 1);

		[$info, $object] = $this->reader->dictionary(doc: $doc, value: $dict['Info']);

		$this->assertInstanceOf(PDFValueObject::class, $info);
		$this->assertSame('A', $this->reader->text(value: $info['Author']));
		$this->assertNull($object);
	}

	public function testAnIndirectDictionaryComesWithItsObject(): void {
		$doc = self::doc(objects: [1 => '<< /Type /Catalog /Info 2 0 R >>', 2 => '<< /Author (B) >>', 3 => '42']);

		[$info, $object] = $this->reader->dictionary(doc: $doc, value: '2 0 R');
		$this->assertInstanceOf(PDFValueObject::class, $info);
		$this->assertSame('B', $this->reader->text(value: $info['Author']));
		$this->assertInstanceOf(PDFObject::class, $object);
		$this->assertSame(2, $object->get_oid());

		[$none, $notADictionary] = $this->reader->dictionary(doc: $doc, value: '3 0 R');
		$this->assertNull($none);
		$this->assertInstanceOf(PDFObject::class, $notADictionary);

		$this->assertSame([null, null], $this->reader->dictionary(doc: $doc, value: '9 0 R'));
		$this->assertSame([null, null], $this->reader->dictionary(doc: $doc, value: 'no reference'));
	}

	public function testTheRootObjectIsTheTrailersRoot(): void {
		$doc  = self::doc(objects: [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => '<< /Type /Pages /Kids [ ] /Count 0 >>']);
		$root = $this->reader->rootObject(doc: $doc);

		$this->assertInstanceOf(PDFObject::class, $root);
		$this->assertSame(1, $root->get_oid());
	}

	public function testThePagesAreEveryObjectOfTypePageInObjectOrder(): void {
		$doc = self::doc(
			objects: [
				1 => '<< /Type /Catalog /Pages 2 0 R >>',
				2 => '<< /Type /Pages /Kids [ 5 0 R 3 0 R ] /Count 2 >>',
				3 => '<< /Type /Page /Parent 2 0 R >>',
				4 => '<< /Type /Font >>',
				5 => '<< /Type /Page /Parent 2 0 R >>',
				6 => '[ 1 2 ]',
			]
		);

		$oids = array_map(static fn (PDFObject $page): int => $page->get_oid(), $this->reader->pages(doc: $doc));

		$this->assertSame([3, 5], $oids);
	}

	public function testNamePairsAreReadFromTheLeavesAndTheKids(): void {
		$doc = self::doc(
			objects: [
				1 => '<< /Type /Catalog /Names << /EmbeddedFiles 2 0 R >> >>',
				2 => '<< /Names [ (a.txt) 5 0 R ] /Kids [ 3 0 R 4 0 R ] >>',
				3 => '<< /Names [ (b.txt) 6 0 R (c.txt) 7 0 R (odd) ] >>',
				4 => '<< /Limits [ (x) (y) ] >>',
			]
		);

		$pairs = $this->reader->namePairs(doc: $doc, node: '2 0 R');

		$this->assertSame(['a.txt', 'b.txt', 'c.txt'], array_column($pairs, 0));
		$this->assertSame([[5], [6], [7]], array_map(fn (array $pair): array => $this->reader->references(value: $pair[1]), $pairs));
	}

	public function testNamePairsStopBelowSixteenLevelsAndOnAMissingNode(): void {
		$doc = self::doc(objects: [1 => '<< /Names [ (loop) 1 0 R ] /Kids [ 1 0 R ] >>']);

		$this->assertCount(17, $this->reader->namePairs(doc: $doc, node: '1 0 R'));
		$this->assertSame([], $this->reader->namePairs(doc: $doc, node: '9 0 R'));
	}
}
