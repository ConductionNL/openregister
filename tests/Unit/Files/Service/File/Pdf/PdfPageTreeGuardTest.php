<?php

/**
 * PdfPageTreeGuard: a page tree that reaches a node twice is refused before
 * sapp walks it (sapp recurses without a visited set, until memory_limit);
 * an ordinary or nested tree still loads, and bytes sapp cannot read are left
 * to sapp.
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
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
class PdfPageTreeGuardTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		if (class_exists(PDFDoc::class) === false) {
			$this->markTestSkipped('ddn/sapp (PDFDoc) is not installed in this environment.');
		}

	}//end setUp()

	/**
	 * A PDF with a classic xref; object 1 is the catalog pointing at 2.
	 *
	 * @param array<int, string> $objects Object id => body, from 2 up (1 replaces the catalog).
	 * @param string             $root    The trailer's /Root value, or '' for none.
	 *
	 * @return string The PDF bytes.
	 */
	private static function pdf(array $objects, string $root='1 0 R'): string {
		$objects += [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
		ksort($objects);
		$out     = "%PDF-1.7\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($out);
			$out          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$size = max(array_keys($objects)) + 1;
		$xref = strlen($out);
		$out .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
		for ($oid = 1; $oid < $size; $oid++) {
			$out .= isset($offsets[$oid]) ? sprintf("%010d 00000 n \n", $offsets[$oid]) : "0000000000 65535 f \n";
		}

		return $out . "trailer\n<< /Size " . $size . ($root === '' ? '' : " /Root " . $root) . " >>\nstartxref\n" . $xref . "\n%%EOF\n";

	}//end pdf()

	/**
	 * One page object body.
	 *
	 * @param int $parent The parent id.
	 *
	 * @return string The body.
	 */
	private static function page(int $parent): string {
		return '<< /Type /Page /Parent ' . $parent . ' 0 R /MediaBox [ 0 0 612 792 ] >>';

	}//end page()

	public function testAPagesNodeListingItselfIsRefused(): void {
		$bytes = self::pdf([2 => '<< /Type /Pages /Kids [ 2 0 R ] /Count 1 >>']);

		$this->assertFalse(PdfPageTreeGuard::isTree(bytes: $bytes));
		$this->assertFalse(PdfPageTreeGuard::load(bytes: $bytes));

	}//end testAPagesNodeListingItselfIsRefused()

	public function testADeeperCycleBackToAnAncestorIsRefused(): void {
		$bytes = self::pdf(
			[
				2 => '<< /Type /Pages /Kids [ 3 0 R 4 0 R ] /Count 2 >>',
				3 => self::page(2),
				4 => '<< /Type /Pages /Parent 2 0 R /Kids [ 5 0 R ] /Count 1 >>',
				5 => '<< /Type /Pages /Parent 4 0 R /Kids [ 2 0 R ] /Count 1 >>',
			]
		);

		$this->assertFalse(PdfPageTreeGuard::load(bytes: $bytes));

	}//end testADeeperCycleBackToAnAncestorIsRefused()

	public function testAPageListedTwiceIsRefused(): void {
		$bytes = self::pdf(
			[
				2 => '<< /Type /Pages /Kids [ 3 0 R 3 0 R ] /Count 2 >>',
				3 => self::page(2),
			]
		);

		$this->assertFalse(PdfPageTreeGuard::isTree(bytes: $bytes));

	}//end testAPageListedTwiceIsRefused()

	public function testANestedTreeLoadsWithEveryPage(): void {
		$bytes = self::pdf(
			[
				2 => '<< /Type /Pages /Kids [ 3 0 R 4 0 R ] /Count 3 >>',
				3 => self::page(2),
				4 => '<< /Type /Pages /Parent 2 0 R /Kids [ 5 0 R 6 0 R ] /Count 2 >>',
				5 => self::page(4),
				6 => self::page(4),
			]
		);

		$doc = PdfPageTreeGuard::load(bytes: $bytes);

		$this->assertInstanceOf(PDFDoc::class, $doc);
		$this->assertSame(3, $doc->get_page_count());

	}//end testANestedTreeLoadsWithEveryPage()

	public function testBytesWithoutAReadableRootAreLeftToSapp(): void {
		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: 'not a pdf'));
		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: self::pdf([])));

	}//end testBytesWithoutAReadableRootAreLeftToSapp()

	public function testATrailerWithoutARootIsLeftToSapp(): void {
		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: self::pdf([2 => '<< /Type /Pages /Kids [ 2 0 R ] /Count 1 >>'], root: '')));

	}//end testATrailerWithoutARootIsLeftToSapp()

	public function testARootThatIsNoReferenceIsLeftToSapp(): void {
		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: self::pdf([2 => '<< /Type /Pages /Kids [ 2 0 R ] /Count 1 >>'], root: '1')));

	}//end testARootThatIsNoReferenceIsLeftToSapp()

	public function testACatalogWithoutPagesIsLeftToSapp(): void {
		$bytes = self::pdf([1 => '<< /Type /Catalog >>', 2 => '<< /Type /Pages /Kids [ 2 0 R ] /Count 1 >>']);

		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: $bytes));

	}//end testACatalogWithoutPagesIsLeftToSapp()

	public function testPagesThatIsNoReferenceIsLeftToSapp(): void {
		$bytes = self::pdf([1 => '<< /Type /Catalog /Pages 2 >>', 2 => '<< /Type /Pages /Kids [ 2 0 R ] /Count 1 >>']);

		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: $bytes));

	}//end testPagesThatIsNoReferenceIsLeftToSapp()

	public function testASingleKidReferenceIsWalked(): void {
		$this->assertFalse(PdfPageTreeGuard::isTree(bytes: self::pdf([2 => '<< /Type /Pages /Kids 2 0 R /Count 1 >>'])));
		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: self::pdf([2 => '<< /Type /Pages /Kids 3 0 R /Count 1 >>', 3 => self::page(2)])));

	}//end testASingleKidReferenceIsWalked()

	public function testKidsThatAreNoReferencesEndTheWalk(): void {
		$this->assertTrue(PdfPageTreeGuard::isTree(bytes: self::pdf([2 => '<< /Type /Pages /Kids 2 /Count 1 >>'])));

	}//end testKidsThatAreNoReferencesEndTheWalk()
}//end class
