<?php

/**
 * PdfTextReplacerTest
 *
 * Unit tests for {@see \OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer}
 * covering the replace → validate → fail-closed pipeline plus the
 * adjacent-duplicate placeholder collapse helper.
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

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeter;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see PdfTextReplacer}.
 *
 * Fixtures are synthesised in-test (per the change spec — no binary
 * blobs checked into the repo). The minimal one-page fixture follows
 * the SAPP PoC shape: one FlateDecode-compressed content stream, one
 * Helvetica/WinAnsi font, one Tj operator emitting the needle text.
 */
class PdfTextReplacerTest extends TestCase {

	/**
	 * Mock logger used to capture diagnostic surface emissions.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * System-under-test instance, recreated per test in setUp.
	 *
	 * @var PdfTextReplacer
	 */
	private PdfTextReplacer $replacer;

	/**
	 * Reset the system-under-test before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// PdfTextReplacer is backed by the optional `ddn/sapp` library
		// (fetched from a Codeberg VCS repo). Some deploy/CI containers
		// ship without it; skip rather than error so the gateable subset
		// stays honest where the dependency is absent.
		if (class_exists(\ddn\sapp\PDFDoc::class) === false) {
			$this->markTestSkipped('ddn/sapp (PDFDoc) is not installed in this environment.');
		}

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->replacer = new PdfTextReplacer(logger: $this->logger);
	}//end setUp()

	/**
	 * Build a minimal one-page PDF containing a single Tj operator
	 * emitting `$bodyText` in Helvetica/WinAnsi.
	 *
	 * @param string $bodyText The body text to embed in the Tj operand.
	 *
	 * @return string The synthesised PDF bytes.
	 */
	private static function buildFixture(string $bodyText): string {
		$contentStream = "BT\n/F1 12 Tf\n72 720 Td\n(" . $bodyText . ") Tj\nET\n";
		$compressed = gzcompress($contentStream, 6);
		if ($compressed === false) {
			throw new \RuntimeException('gzcompress failed in fixture builder');
		}

		$obj = static function (int $oid, string $body): string {
			return $oid . " 0 obj\n" . $body . "\nendobj\n";
		};

		$obj1 = $obj(1, "<<\n  /Type /Catalog\n  /Pages 2 0 R\n>>");
		$obj2 = $obj(2, "<<\n  /Type /Pages\n  /Kids [ 3 0 R ]\n  /Count 1\n>>");
		$obj3 = $obj(
			3,
			"<<\n  /Type /Page\n  /Parent 2 0 R\n"
			. "  /MediaBox [ 0 0 612 792 ]\n"
			. "  /Resources <<\n    /Font << /F1 5 0 R >>\n    /ProcSet [ /PDF /Text ]\n  >>\n"
			. "  /Contents 4 0 R\n>>"
		);
		$obj4 = $obj(
			4,
			"<<\n  /Length " . strlen($compressed) . "\n  /Filter /FlateDecode\n>>\n"
			. "stream\n" . $compressed . "\nendstream"
		);
		$obj5 = $obj(
			5,
			"<<\n  /Type /Font\n  /Subtype /Type1\n  /BaseFont /Helvetica\n  /Encoding /WinAnsiEncoding\n>>"
		);

		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ([1 => $obj1, 2 => $obj2, 3 => $obj3, 4 => $obj4, 5 => $obj5] as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf .= $body;
		}

		$xrefStart = strlen($pdf);
		$pdf .= "xref\n0 6\n0000000000 65535 f \n";
		foreach ([1, 2, 3, 4, 5] as $oid) {
			$pdf .= sprintf("%010d 00000 n \n", $offsets[$oid]);
		}

		$pdf .= "trailer\n<<\n  /Size 6\n  /Root 1 0 R\n>>\nstartxref\n" . $xrefStart . "\n%%EOF\n";

		return $pdf;
	}//end buildFixture()

	/**
	 * Build a minimal one-page PDF carrying a `/StructTreeRoot`,
	 * `/MarkInfo << /Marked true >>` and `$structElemCount` `/StructElem`
	 * objects (tag-preserving-redaction fixture shape — mirrors
	 * {@see \OCA\OpenRegister\Tests\Unit\Service\File\Pdf\PdfStructureInspectorTest::buildTaggedFixture()}).
	 *
	 * @param string $bodyText The body text to embed in the Tj operand.
	 * @param int $structElemCount Number of `/StructElem` objects to emit.
	 *
	 * @return string The synthesised PDF bytes.
	 */
	private static function buildTaggedFixture(string $bodyText, int $structElemCount = 3): string {
		$contentStream = "BT\n/F1 12 Tf\n72 720 Td\n(" . $bodyText . ") Tj\nET\n";
		$compressed = gzcompress($contentStream, 6);
		if ($compressed === false) {
			throw new \RuntimeException('gzcompress failed in fixture builder');
		}

		$obj = static function (int $oid, string $body): string {
			return $oid . " 0 obj\n" . $body . "\nendobj\n";
		};

		$structElemRefs = [];
		for ($i = 0; $i < $structElemCount; $i++) {
			$structElemRefs[] = (8 + $i) . ' 0 R';
		}

		$objects = [];
		$objects[1] = $obj(1, "<<\n  /Type /Catalog\n  /Pages 2 0 R\n  /StructTreeRoot 6 0 R\n  /MarkInfo 7 0 R\n>>");
		$objects[2] = $obj(2, "<<\n  /Type /Pages\n  /Kids [ 3 0 R ]\n  /Count 1\n>>");
		$objects[3] = $obj(
			3,
			"<<\n  /Type /Page\n  /Parent 2 0 R\n"
			. "  /MediaBox [ 0 0 612 792 ]\n"
			. "  /Resources <<\n    /Font << /F1 5 0 R >>\n    /ProcSet [ /PDF /Text ]\n  >>\n"
			. "  /Contents 4 0 R\n  /StructParents 0\n>>"
		);
		$objects[4] = $obj(
			4,
			"<<\n  /Length " . strlen($compressed) . "\n  /Filter /FlateDecode\n>>\n"
			. "stream\n" . $compressed . "\nendstream"
		);
		$objects[5] = $obj(
			5,
			"<<\n  /Type /Font\n  /Subtype /Type1\n  /BaseFont /Helvetica\n  /Encoding /WinAnsiEncoding\n>>"
		);
		$objects[6] = $obj(6, "<<\n  /Type /StructTreeRoot\n  /K [ " . implode(' ', $structElemRefs) . " ]\n>>");
		$objects[7] = $obj(7, "<<\n  /Marked true\n>>");

		for ($i = 0; $i < $structElemCount; $i++) {
			$oid = (8 + $i);
			$objects[$oid] = $obj($oid, "<<\n  /Type /StructElem\n  /S /P\n  /P 6 0 R\n  /Pg 3 0 R\n>>");
		}

		ksort($objects);

		$pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf .= $body;
		}

		$maxOid = max(array_keys($objects));
		$xrefStart = strlen($pdf);
		$pdf .= "xref\n0 " . ($maxOid + 1) . "\n0000000000 65535 f \n";
		for ($oid = 1; $oid <= $maxOid; $oid++) {
			$pdf .= sprintf("%010d 00000 n \n", $offsets[$oid]);
		}

		$pdf .= "trailer\n<<\n  /Size " . ($maxOid + 1) . "\n  /Root 1 0 R\n>>\nstartxref\n" . $xrefStart . "\n%%EOF\n";

		return $pdf;
	}//end buildTaggedFixture()

	/**
	 * Happy path: a fixture containing "Jan Jansen" with a clean
	 * substitution map produces an output that re-extracts to the
	 * placeholder, contains no residual entity text, and is a valid PDF.
	 *
	 * @return void
	 */
	public function testReplaceInPdfHappyPath(): void {
		$pdf = self::buildFixture(bodyText: 'Aanvraag van Jan Jansen voor het loket.');

		$output = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
		)->bytes;

		// Output MUST be a valid PDF (starts with %PDF-, ends with %%EOF).
		$this->assertStringStartsWith('%PDF-', $output);
		$this->assertStringEndsWith("%%EOF\n", $output);

		// Re-extract and assert the placeholder is present and the original
		// entity text is gone.
		$extracted = (new PdfExtractor(logger: $this->logger))->extractText(pdfBytes: $output);

		$this->assertStringContainsString('[PERSON: 1]', $extracted);
		$this->assertStringNotContainsString('Jan Jansen', $extracted);
	}//end testReplaceInPdfHappyPath()

	/**
	 * Empty substitutions map → input returned unchanged (early-exit).
	 *
	 * @return void
	 */
	public function testReplaceInPdfEmptySubstitutionsIsNoOp(): void {
		$pdf = self::buildFixture(bodyText: 'Aanvraag van Jan Jansen voor het loket.');
		$output = $this->replacer->replaceInPdf(pdfBytes: $pdf, plan: new RedactionPlan(substitutions: [], strict: false))->bytes;

		$this->assertSame($pdf, $output);
	}//end testReplaceInPdfEmptySubstitutionsIsNoOp()

	/**
	 * Lenient default ($strict = false, ad-hoc replace — docx parity): when
	 * residual entity text remains the gate MUST emit a PII-redacted warning
	 * to the logger and MUST NOT throw — the partial PDF reaches the caller.
	 *
	 * @return void
	 */
	public function testValidateOutputLogsWarningOnResidualWithoutThrowing(): void {
		$pdfContainingNeedle = self::buildFixture(bodyText: 'De heer Jansen bezocht het loket.');

		$this->logger
			->expects(matcher: self::once())
			->method('warning')
			->with(
				self::matchesRegularExpression('/Partial anonymisation/i'),
				self::callback(function (array $context): bool {
					// PII redaction: context MUST NOT contain the actual entity text.
					if (strpos((string)json_encode($context), 'Jansen') !== false) {
						return false;
					}

					return ($context['residual_count'] ?? 0) > 0
						&& ($context['stage'] ?? null) === 'validate.assert';
				})
			);

		$this->replacer->validateOutput(
			output: new SerialisedPdf(bytes: $pdfContainingNeedle),
			plan: new RedactionPlan(substitutions: ['Jansen' => '[PERSON: 1]'], strict: false)
		);
	}//end testValidateOutputLogsWarningOnResidualWithoutThrowing()

	/**
	 * Best-effort policy ($strict = true, entity anonymisation): residual entity
	 * text no longer fails closed. validateOutput RETURNS the residual needles
	 * (and logs a PII-free warning) so the caller can still produce the file and
	 * surface a warning for the operator to iterate on. (Previously this threw
	 * `PdfAnonymisationException(REASON_VALIDATION_FAILED)`.)
	 *
	 * @return void
	 */
	public function testValidateOutputReturnsResidualsWhenStrict(): void {
		$pdfContainingNeedle = self::buildFixture(bodyText: 'De heer Jansen bezocht het loket.');

		$residuals = $this->replacer->validateOutput(
			output: new SerialisedPdf(bytes: $pdfContainingNeedle),
			plan: new RedactionPlan(substitutions: ['Jansen' => '[PERSON: 1]'], strict: true)
		);

		// The unredacted needle is reported back (no exception thrown).
		self::assertContains('Jansen', $residuals);
	}//end testValidateOutputReturnsResidualsWhenStrict()

	/**
	 * A strict run refuses an output the parser cannot re-read: the residual
	 * check cannot run, so no unchecked file may be written. The refusal
	 * carries counts only, never document text.
	 *
	 * @return void
	 */
	public function testValidateOutputRefusesUnreadableOutputWhenStrict(): void {
		$unreadable = 'Jan Jansen is not a PDF';

		try {
			$this->replacer->validateOutput(
				output: new SerialisedPdf(bytes: $unreadable),
				plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: true)
			);
			self::fail('A strict run must refuse an output it cannot re-read.');
		} catch (PdfAnonymisationException $e) {
			self::assertSame(PdfAnonymisationException::REASON_VALIDATION_FAILED, $e->getReason());
			self::assertSame(
				['stage' => 'validate.extract', 'output_bytes' => strlen($unreadable)],
				$e->getDiagnostic()
			);
			self::assertStringNotContainsString('Jansen', $e->getMessage());
		}
	}//end testValidateOutputRefusesUnreadableOutputWhenStrict()

	/**
	 * A lenient run returns an unreadable output unchecked, with a PII-free warning.
	 *
	 * @return void
	 */
	public function testValidateOutputSkipsUnreadableOutputWhenLenient(): void {
		$this->logger
			->expects(matcher: self::once())
			->method('warning')
			->with(
				self::matchesRegularExpression('/re-extraction skipped/i'),
				self::callback(static function (array $context): bool {
					return strpos((string)json_encode($context), 'Jansen') === false
						&& ($context['stage'] ?? null) === 'validate.extract';
				})
			);

		$residuals = $this->replacer->validateOutput(
			output: new SerialisedPdf(bytes: 'Jan Jansen is not a PDF'),
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
		);

		self::assertSame([], $residuals);
	}//end testValidateOutputSkipsUnreadableOutputWhenLenient()

	/**
	 * Validation gate passes silently when the PDF contains only the
	 * placeholder and no residual entity text.
	 *
	 * @return void
	 */
	public function testValidateOutputPassesWhenClean(): void {
		$pdf = self::buildFixture(bodyText: 'Aanvraag van [PERSON: 1] voor het loket.');

		// No exception expected; no residual needles returned.
		$residuals = $this->replacer->validateOutput(
			output: new SerialisedPdf(bytes: $pdf),
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
		);

		self::assertSame([], $residuals);
	}//end testValidateOutputPassesWhenClean()

	/**
	 * Adjacent-duplicate placeholder collapse — covers the variant-driven
	 * split case (`[PERSON: 1] [PERSON: 1]` → `[PERSON: 1]`).
	 *
	 * @return void
	 */
	public function testCollapseAdjacentDuplicates(): void {
		$input = 'Aanvraag van [PERSON: 1] [PERSON: 1] voor het loket.';
		$expected = 'Aanvraag van [PERSON: 1] voor het loket.';

		$this->assertSame(
			$expected,
			PdfTextReplacer::collapseAdjacentDuplicatePlaceholders(text: $input)
		);
	}//end testCollapseAdjacentDuplicates()

	/**
	 * Collapse handles runs of 3+ duplicates and varied separators.
	 *
	 * The pattern matches `[PERSON: 1]\t[PERSON: 1]-_[PERSON: 1]` (three
	 * duplicates separated by tab + hyphen + underscore) and replaces it
	 * with a single `[PERSON: 1]`. The leading "Mr " and trailing " said
	 * hi." are outside the match and survive unchanged.
	 *
	 * @return void
	 */
	public function testCollapseAdjacentDuplicatesHandlesVariedSeparators(): void {
		$input = "Mr [PERSON: 1]\t[PERSON: 1]-_[PERSON: 1] said hi.";
		$expected = 'Mr [PERSON: 1] said hi.';

		$this->assertSame(
			$expected,
			PdfTextReplacer::collapseAdjacentDuplicatePlaceholders(text: $input)
		);
	}//end testCollapseAdjacentDuplicatesHandlesVariedSeparators()

	/**
	 * Collapse leaves DIFFERENT adjacent placeholders alone.
	 *
	 * @return void
	 */
	public function testCollapseAdjacentDuplicatesLeavesDifferentPlaceholdersAlone(): void {
		$input = 'Both [PERSON: 1] [PERSON: 2] attended.';
		$this->assertSame(
			$input,
			PdfTextReplacer::collapseAdjacentDuplicatePlaceholders(text: $input)
		);
	}//end testCollapseAdjacentDuplicatesLeavesDifferentPlaceholdersAlone()

	/**
	 * Tagged input whose redaction does not touch any content stream (the
	 * substitution needle is absent from the fixture) — SAPP has zero
	 * marked-content awareness, so this is the only case the conservative
	 * rule can honestly attest as `preserved: true`.
	 *
	 * @return void
	 */
	public function testTaggedPreservationAttested(): void {
		$pdf = self::buildTaggedFixture(bodyText: 'Aanvraag met tags.', structElemCount: 4);

		$structureResult = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['NietAanwezigeNaam' => '[PERSON: 1]'], strict: false, preserveStructure: true)
		)->structurePreservation;

		self::assertInstanceOf(StructurePreservation::class, $structureResult);
		self::assertTrue($structureResult->requested);
		self::assertTrue($structureResult->preserved);
		self::assertSame(4, $structureResult->tagCountBefore);
		self::assertSame(4, $structureResult->tagCountAfter);
		self::assertSame([], $structureResult->lossReasons);
	}//end testTaggedPreservationAttested()

	/**
	 * Tagged input whose redaction DOES mutate content-stream text — the
	 * tag→content correspondence can no longer be guaranteed, so the engine
	 * reports the loss explicitly instead of silently flattening.
	 *
	 * @return void
	 */
	public function testTaggedLossIsReportedNotSilent(): void {
		$pdf = self::buildTaggedFixture(bodyText: 'Aanvraag van Jan Jansen.', structElemCount: 2);

		$structureResult = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false, preserveStructure: true)
		)->structurePreservation;

		self::assertInstanceOf(StructurePreservation::class, $structureResult);
		self::assertTrue($structureResult->requested);
		self::assertFalse($structureResult->preserved);
		self::assertSame(2, $structureResult->tagCountBefore);
		self::assertSame(2, $structureResult->tagCountAfter);
		self::assertContains(StructurePreservation::LOSS_REASON_MARKED_CONTENT_BROKEN, $structureResult->lossReasons);
	}//end testTaggedLossIsReportedNotSilent()

	/**
	 * Structure-tree loss on the SAPP rebuild is surfaced, not hidden.
	 *
	 * Real SAPP rebuilds are comprehensive (walk every object oid in the
	 * document, so a well-formed structure tree naturally survives) — this
	 * degradation mode is exercised via an injected {@see PdfStructureInspector}
	 * double that reports the tree gone on the after-measurement, isolating
	 * the attestation branch from SAPP's own (already-tested) rebuild
	 * behaviour.
	 *
	 * @return void
	 */
	public function testStructTreeDroppedIsReported(): void {
		// countStructElements is called twice (before + after the in-place
		// mutation); both return the SAME count (3) so the drop is detected
		// via the isTagged()-after signal alone — pinning the "StructTreeRoot
		// survived" leg of the conservative rule independently of the count
		// leg (design.md D1's third gate condition).
		$inspector = $this->createMock(PdfStructureInspector::class);
		$inspector->expects(self::exactly(2))
			->method('countStructElements')
			->willReturn(3);
		$inspector->expects(self::once())
			->method('isTagged')
			->willReturn(false);

		$replacer = new PdfTextReplacer(logger: $this->logger, structureMeter: new PdfStructureMeter(structureInspector: $inspector));

		$pdf = self::buildTaggedFixture(bodyText: 'Aanvraag met tags.', structElemCount: 3);

		$structureResult = $replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Onbekend' => '[PERSON: 1]'], strict: false, preserveStructure: true)
		)->structurePreservation;

		self::assertInstanceOf(StructurePreservation::class, $structureResult);
		self::assertFalse($structureResult->preserved);
		self::assertContains(StructurePreservation::LOSS_REASON_STRUCTTREEROOT_DROPPED, $structureResult->lossReasons);
	}//end testStructTreeDroppedIsReported()

	/**
	 * Default (absent `preserveStructure`) resolves to auto, which preserves
	 * a tagged input without an explicit opt-in.
	 *
	 * @return void
	 */
	public function testAutoPreservesTaggedByDefault(): void {
		$pdf = self::buildTaggedFixture(bodyText: 'Aanvraag met tags.', structElemCount: 1);

		$structureResult = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Onbekend' => '[PERSON: 1]'], strict: false)
		)->structurePreservation;

		self::assertInstanceOf(StructurePreservation::class, $structureResult);
		self::assertTrue($structureResult->requested);
	}//end testAutoPreservesTaggedByDefault()

	/**
	 * Explicit `preserveStructure: false` skips preservation entirely but
	 * still measures and reports the tag count.
	 *
	 * @return void
	 */
	public function testExplicitFalseSkipsButMeasures(): void {
		$pdf = self::buildTaggedFixture(bodyText: 'Aanvraag van Jan Jansen.', structElemCount: 3);

		$structureResult = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false, preserveStructure: false)
		)->structurePreservation;

		self::assertInstanceOf(StructurePreservation::class, $structureResult);
		self::assertFalse($structureResult->requested);
		self::assertFalse($structureResult->preserved);
		self::assertSame([], $structureResult->lossReasons);
		self::assertSame(3, $structureResult->tagCountBefore);
	}//end testExplicitFalseSkipsButMeasures()

	/**
	 * An untagged input redacted with preservation requested (default auto)
	 * reports zero counts and `input-not-tagged` — not applicable, not a
	 * failure.
	 *
	 * @return void
	 */
	public function testUntaggedReportsNotApplicable(): void {
		$pdf = self::buildFixture(bodyText: 'Aanvraag van Jan Jansen voor het loket.');

		$structureResult = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
		)->structurePreservation;

		self::assertInstanceOf(StructurePreservation::class, $structureResult);
		self::assertSame(0, $structureResult->tagCountBefore);
		self::assertSame(0, $structureResult->tagCountAfter);
		self::assertFalse($structureResult->preserved);
		self::assertContains(StructurePreservation::LOSS_REASON_INPUT_NOT_TAGGED, $structureResult->lossReasons);
	}//end testUntaggedReportsNotApplicable()

	/**
	 * Byte-stability guard (REQ-ORTPR-005): introducing structure
	 * preservation MUST NOT change the redacted output of an untagged PDF —
	 * the produced bytes are identical regardless of `$preserveStructure`.
	 *
	 * @return void
	 */
	public function testUntaggedOutputByteStable(): void {
		$pdf = self::buildFixture(bodyText: 'Aanvraag van Jan Jansen voor het loket.');

		$outputWithoutOption = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
		)->bytes;

		$outputExplicitFalse = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false, preserveStructure: false)
		)->bytes;

		$outputExplicitTrue = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false, preserveStructure: true)
		)->bytes;

		self::assertSame($outputWithoutOption, $outputExplicitFalse);
		self::assertSame($outputWithoutOption, $outputExplicitTrue);
	}//end testUntaggedOutputByteStable()

	/**
	 * A Word-style PDF (WinAnsi TrueType subsets, tests/fixtures/pdf/testdoc.pdf)
	 * is redacted without residuals. With ddn/sapp 5c406e91 this threw a
	 * TypeError in the fallback-font insert (PDFDoc.php:1156).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function testReplaceInWordStyleFixture(): void {
		$pdf = (string) file_get_contents(filename: __DIR__ . '/../../../../../fixtures/pdf/testdoc.pdf');

		$result = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(substitutions: ['SAPP' => '[PERSON: 1]'], strict: true)
		);

		self::assertSame([], $result->residualEntities);
		$extracted = (new PdfExtractor(logger: $this->logger))->extractText(pdfBytes: $result->bytes);
		self::assertStringNotContainsString('SAPP', $extracted);
	}//end testReplaceInWordStyleFixture()

	/**
	 * A LibreOffice-written PDF (Carlito subsets listed WinAnsi but recoded to
	 * glyph codes 0x01..) is redacted without residuals: an e-mail address and
	 * a phone number. With ddn/sapp 5c406e91 every needle stayed a residual.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function testReplaceInLibreOfficeFixture(): void {
		$pdf = (string) file_get_contents(filename: __DIR__ . '/../../../../../fixtures/pdf/libreoffice-carlito.pdf');

		$result = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(
				substitutions: [
					'woo.contact@zuiddrecht.example' => '[EMAIL: 1]',
					'06-12345678'                    => '[PHONE: 1]',
				],
				strict: true
			)
		);

		self::assertSame([], $result->residualEntities);
		$extracted = (new PdfExtractor(logger: $this->logger))->extractText(pdfBytes: $result->bytes);
		self::assertStringNotContainsString('woo.contact@zuiddrecht.example', $extracted);
		self::assertStringNotContainsString('06-12345678', $extracted);
	}//end testReplaceInLibreOfficeFixture()

	/**
	 * A scanned page OCR'd by Tesseract 5.3.4 (`tesseract scan.png out pdf`,
	 * tests/fixtures/pdf/tesseract-ocr-layer.pdf): the recognised text is an
	 * invisible layer in a Type0 Identity-H GlyphLessFont whose ToUnicode CMap is
	 * the one range `<0000> <FFFF> <0000>`, one hex TJ operand per word with its
	 * trailing space or comma. A name, a BSN and an e-mail address leave the text
	 * layer without residuals. With ddn/sapp 610eaf69 none of them was replaced
	 * (the wide range was dropped), so the anonymised copy kept all three.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function testReplaceInTesseractOcrTextLayer(): void {
		$pdf = (string) file_get_contents(filename: __DIR__ . '/../../../../../fixtures/pdf/tesseract-ocr-layer.pdf');

		$result = $this->replacer->replaceInPdf(
			pdfBytes: $pdf,
			plan: new RedactionPlan(
				substitutions: [
					'123456782'           => '[BSN: 1]',
					'j.jansen@example.nl' => '[EMAIL: 2]',
					'Jansen'              => '[PERSON: 3]',
				],
				strict: true
			)
		);

		self::assertSame(expected: [], actual: $result->residualEntities);
		$extracted = (new PdfExtractor(logger: $this->logger))->extractText(pdfBytes: $result->bytes);
		self::assertStringNotContainsString(needle: '123456782', haystack: $extracted);
		self::assertStringNotContainsString(needle: 'jansen', haystack: strtolower(string: $extracted));
		self::assertStringContainsString(needle: 'Geachte', haystack: $extracted);
	}//end testReplaceInTesseractOcrTextLayer()
}//end class
