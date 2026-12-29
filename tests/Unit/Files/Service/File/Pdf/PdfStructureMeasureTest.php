<?php

/**
 * PdfStructureMeasureTest
 *
 * Unit tests for the structure-tree measurement around a redaction run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard;
use PHPUnit\Framework\TestCase;

/**
 * Pins the before/after counts, the carried option and the no-op block.
 *
 * @spec openspec/specs/tag-preserving-redaction/spec.md
 */
class PdfStructureMeasureTest extends TestCase {

	/**
	 * Skip when ddn/sapp is not installed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(PDFDoc::class) === false) {
			$this->markTestSkipped('ddn/sapp (PDFDoc) is not installed in this environment.');
		}
	}//end setUp()

	/**
	 * The loaded fixture document.
	 *
	 * @return PDFDoc The untagged fixture.
	 */
	private function fixtureDoc(): PDFDoc {
		$doc = PdfPageTreeGuard::load(bytes: $this->fixtureBytes());
		self::assertNotFalse($doc);

		return $doc;
	}//end fixtureDoc()

	/**
	 * The untagged fixture bytes.
	 *
	 * @return string The PDF.
	 */
	private function fixtureBytes(): string {
		return (string) file_get_contents(filename: __DIR__ . '/../../../../../fixtures/pdf/testdoc.pdf');
	}//end fixtureBytes()

	/**
	 * After the run the measurement carries the option and both counts, and the tag state.
	 *
	 * @return void
	 */
	public function testAfterCarriesTheOptionTheBeforeCountAndTheAfterState(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->method('countStructElements')->willReturnOnConsecutiveCalls(5, 3);
		$inspector->method('isTagged')->willReturn(true);
		$measure = new PdfStructureMeasure(inspector: $inspector);
		$doc     = $this->fixtureDoc();

		$before = $measure->before(doc: $doc, rawOption: false);
		self::assertSame(['option' => false, 'count' => 5], $before);

		$measurement = $measure->after(doc: $doc, before: $before);
		self::assertFalse($measurement->rawOption);
		self::assertSame(5, $measurement->tagCountBefore);
		self::assertSame(3, $measurement->tagCountAfter);
		self::assertTrue($measurement->structureIntactAfter);
	}//end testAfterCarriesTheOptionTheBeforeCountAndTheAfterState()

	/**
	 * An untagged document counts zero elements before and after.
	 *
	 * @return void
	 */
	public function testUntaggedDocumentCountsZero(): void {
		$measure = new PdfStructureMeasure();
		$doc     = $this->fixtureDoc();

		$measurement = $measure->after(doc: $doc, before: $measure->before(doc: $doc, rawOption: null));

		self::assertNull($measurement->rawOption);
		self::assertSame(0, $measurement->tagCountBefore);
		self::assertSame(0, $measurement->tagCountAfter);
		self::assertFalse($measurement->structureIntactAfter);
	}//end testUntaggedDocumentCountsZero()

	/**
	 * The no-op block reports nothing modified, and an unloadable input falls back to zero elements.
	 *
	 * @return void
	 */
	public function testUnchangedReportsNothingModifiedAndSurvivesUnloadableBytes(): void {
		$measure = new PdfStructureMeasure();

		$block = $measure->unchanged(pdfBytes: $this->fixtureBytes(), preserveStructure: null);
		self::assertSame(0, $block->tagCountBefore);
		self::assertSame(0, $block->tagCountAfter);

		$broken = $measure->unchanged(pdfBytes: 'not a pdf', preserveStructure: true);
		self::assertTrue($broken->requested);
		self::assertSame(0, $broken->tagCountBefore);
		self::assertSame(0, $broken->tagCountAfter);
	}//end testUnchangedReportsNothingModifiedAndSurvivesUnloadableBytes()
}//end class
