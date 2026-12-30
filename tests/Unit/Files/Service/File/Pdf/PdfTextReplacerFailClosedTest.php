<?php

/**
 * PdfTextReplacerFailClosedTest
 *
 * The load and reparse refusals of {@see \OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer}
 * and the no-op path's structure measurement when the bytes or the inspector fail.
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
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Exception\PdfAnonymisationException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\StructurePreservation::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
class PdfTextReplacerFailClosedTest extends TestCase {

	/**
	 * Skip where the optional `ddn/sapp` library is absent, as the other PdfTextReplacer tests do.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(\ddn\sapp\PDFDoc::class) === false) {
			$this->markTestSkipped('ddn/sapp (PDFDoc) is not installed in this environment.');
		}
	}//end setUp()

	/**
	 * Bytes SAPP cannot load are refused with stage `load`, never passed through.
	 *
	 * @return void
	 */
	public function testUnloadableBytesAreRefusedAtLoad(): void {
		$replacer = new PdfTextReplacer(logger: new NullLogger());

		try {
			$replacer->replaceInPdf(
				pdfBytes: 'not a pdf at all',
				plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
			);
			$this->fail('Unloadable bytes must be refused.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame(['stage' => 'load'], $e->getDiagnostic());
			$this->assertSame('SAPP returned false on PDFDoc::from_string', $e->getMessage());
		}
	}//end testUnloadableBytesAreRefusedAtLoad()

	/**
	 * A no-op run on bytes SAPP cannot load returns them unchanged and measures no tags.
	 *
	 * @return void
	 */
	public function testNoOpOnUnloadableBytesMeasuresZeroTags(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->never())->method('countStructElements');
		$replacer = new PdfTextReplacer(logger: new NullLogger(), structure: new PdfStructureMeasure(inspector: $inspector));

		$result = $replacer->replaceInPdf(
			pdfBytes: 'not a pdf at all',
			plan: new RedactionPlan(substitutions: [], strict: false)
		);

		$this->assertSame('not a pdf at all', $result->bytes);
		$this->assertSame(0, $result->structurePreservation->tagCountBefore);
		$this->assertSame(0, $result->structurePreservation->tagCountAfter);
	}//end testNoOpOnUnloadableBytesMeasuresZeroTags()

	/**
	 * When the inspector fails on a no-op run the bytes still come back and the tag count falls back to 0.
	 *
	 * @return void
	 */
	public function testNoOpSurvivesAFailingInspector(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects($this->once())->method('countStructElements')
			->willThrowException(new RuntimeException('inspection broke'));
		$replacer = new PdfTextReplacer(logger: new NullLogger(), structure: new PdfStructureMeasure(inspector: $inspector));
		$pdf = self::buildFixture(bodyText: 'Aanvraag van Jan Jansen.');

		$result = $replacer->replaceInPdf(pdfBytes: $pdf, plan: new RedactionPlan(substitutions: [], strict: false));

		$this->assertSame($pdf, $result->bytes);
		$this->assertSame(0, $result->structurePreservation->tagCountBefore);
		$this->assertSame(0, $result->structurePreservation->tagCountAfter);
	}//end testNoOpSurvivesAFailingInspector()

	/**
	 * A no-op run on a loadable PDF reports the inspector's tag count on both sides.
	 *
	 * @return void
	 */
	public function testNoOpReportsTheInspectorsCount(): void {
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->method('countStructElements')->willReturn(4);
		$replacer = new PdfTextReplacer(logger: new NullLogger(), structure: new PdfStructureMeasure(inspector: $inspector));
		$pdf = self::buildFixture(bodyText: 'Aanvraag van Jan Jansen.');

		$result = $replacer->replaceInPdf(pdfBytes: $pdf, plan: new RedactionPlan(substitutions: [], strict: false));

		$this->assertSame(4, $result->structurePreservation->tagCountBefore);
		$this->assertSame(4, $result->structurePreservation->tagCountAfter);
	}//end testNoOpReportsTheInspectorsCount()

	/**
	 * Metadata sanitisation refuses bytes it cannot reparse instead of returning them with their metadata.
	 *
	 * @return void
	 */
	public function testMetadataSanitisationRefusesUnparseableBytes(): void {
		$replacer = new PdfTextReplacer(logger: new NullLogger());

		try {
			$replacer->sanitizeMetadata(pdfBytes: 'still not a pdf');
			$this->fail('Unparseable bytes must be refused.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame(['stage' => 'sanitize.reparse'], $e->getDiagnostic());
		}
	}//end testMetadataSanitisationRefusesUnparseableBytes()

	/**
	 * Build a minimal one-page PDF with one Tj operator in Helvetica/WinAnsi.
	 *
	 * @param string $bodyText The body text to embed in the Tj operand.
	 *
	 * @return string The synthesised PDF bytes.
	 */
	private static function buildFixture(string $bodyText): string {
		$compressed = gzcompress("BT\n/F1 12 Tf\n72 720 Td\n(" . $bodyText . ") Tj\nET\n", 6);
		if ($compressed === false) {
			throw new RuntimeException('gzcompress failed in fixture builder');
		}

		$bodies = [
			1 => "<<\n  /Type /Catalog\n  /Pages 2 0 R\n>>",
			2 => "<<\n  /Type /Pages\n  /Kids [ 3 0 R ]\n  /Count 1\n>>",
			3 => "<<\n  /Type /Page\n  /Parent 2 0 R\n  /MediaBox [ 0 0 612 792 ]\n"
				. "  /Resources <<\n    /Font << /F1 5 0 R >>\n    /ProcSet [ /PDF /Text ]\n  >>\n  /Contents 4 0 R\n>>",
			4 => "<<\n  /Length " . strlen($compressed) . "\n  /Filter /FlateDecode\n>>\nstream\n" . $compressed . "\nendstream",
			5 => "<<\n  /Type /Font\n  /Subtype /Type1\n  /BaseFont /Helvetica\n  /Encoding /WinAnsiEncoding\n>>",
		];

		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($bodies as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xrefStart = strlen($pdf);
		$pdf .= "xref\n0 6\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		return $pdf . "trailer\n<<\n  /Size 6\n  /Root 1 0 R\n>>\nstartxref\n" . $xrefStart . "\n%%EOF\n";
	}//end buildFixture()
}//end class
