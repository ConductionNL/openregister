<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A PDF's page images go through the image seam in the same anonymisation as its text.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Anonymisation\RedactionRegionCutter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionNotBurnableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWordLocator::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeMediaBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfPageBlanker::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\PdfAnonymisationException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentReplacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\MaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\ExtractedText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\StructurePreservation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationRunRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\BurnedFindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\DossierFiles::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PdfInputProbe::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataObjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\DetectionRunLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\DetectorPass::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\DetectorRegionStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ImageBurns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionTools::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfImageRasterReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfScanPage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfTextLayerWords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfTextLineWidths::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\StoredRegionReader::class)]
final class DocumentProcessingHandlerPdfImageTest extends TestCase {
	use PdfAnonymiseHarness;

	private const ENTITIES = [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']];

	protected function setUp(): void {
		$this->startHarness();
	}//end setUp()

	private function anonymise(string $pdf): void {
		$this->pdfHandler()->anonymize(new DocumentAnonymisationRequest(node: $this->pdfNode($pdf), entities: self::ENTITIES));
	}//end anonymise()

	public function testAPdfRunReplacesTheTextAndBurnsItsPageImageInOneOutput(): void {
		$this->decidedRegion(page: 1);

		$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Geachte Jan Jansen'));

		$text = (new PdfExtractor($this->createMock(\Psr\Log\LoggerInterface::class)))->extractText(pdfBytes: (string)$this->output);
		$this->assertStringNotContainsString('Jan Jansen', $text, 'The text is replaced.');
		$this->assertStringContainsString('Geachte', $text);
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]), 'The region is burned in the same output.');
		$this->assertStringNotContainsString(PdfImageFixture::jpeg(), (string)$this->output);
		$this->assertFalse($this->outputDeleted);
		$this->assertSame('ran', $this->logged->getStepsArray()['image-burner']['outcome']);
	}//end testAPdfRunReplacesTheTextAndBurnsItsPageImageInOneOutput()

	public function testAPdfWithoutDecidedRegionsKeepsItsPageImage(): void {
		$this->decidedRegion(page: null);

		$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Geachte Jan Jansen'));

		$this->assertStringContainsString(PdfImageFixture::jpeg(), (string)$this->output, 'Without a region the image is left as the text path wrote it.');
		$this->assertSame('skipped', $this->logged->getStepsArray()['image-burner']['outcome']);
	}//end testAPdfWithoutDecidedRegionsKeepsItsPageImage()

	public function testAScannedPdfWithoutATextLayerIsBurnedRatherThanRefused(): void {
		$this->decidedRegion(page: 1);

		$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage()));

		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]));
		$this->assertSame('ran', $this->logged->getStepsArray()['image-burner']['outcome']);
	}//end testAScannedPdfWithoutATextLayerIsBurnedRatherThanRefused()

	public function testAScannedPdfWhoseFindingHasNoBoxYetIsLocatedAndBurned(): void {
		$relation = new EntityRelation();
		$relation->setId(7);
		$relation->setEntityId(3);
		$relation->setConfidence(1.0);
		$relation->setDetectionMethod('manual');
		$this->relations->method('findEntitiesForFile')->willReturn(
			[['relation_id' => 7, 'entity_id' => 3, 'confidence' => 1.0, 'entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen']]
		);
		$this->relations->method('find')->with(7)->willReturn($relation);
		$this->relations->method('findByFileId')->willReturn([$relation]);
		$this->ocrWordsOnTheScan(
			[
				['text' => 'Jan', 'page' => 1, 'box' => ['x' => 0.0, 'y' => 0.0, 'w' => 0.1, 'h' => 0.25]],
				['text' => 'Jansen', 'page' => 1, 'box' => ['x' => 0.12, 'y' => 0.0, 'w' => 0.13, 'h' => 0.25]],
			]
		);

		$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage()));

		$this->assertSame(1, $relation->getPage(), 'The finding added by hand is located on the OCR words.');
		$burned = PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]);
		$this->assertSame(["\0\0\0"], $burned, 'and burned, not refused for the missing text layer.');
	}//end testAScannedPdfWhoseFindingHasNoBoxYetIsLocatedAndBurned()

	public function testABurnedScanIsVerifiedForTheValuesOfItsRegions(): void {
		$this->decidedRegion(page: 1);
		$this->relations->method('findEntitiesForFile')->willReturn(
			[['relation_id' => 7, 'entity_id' => 3, 'confidence' => 0.9, 'entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen']]
		);
		$handler = $this->pdfHandler();

		$scan = $this->pdfNode(PdfImageFixture::onePage(PdfImageFixture::jpegImage()));
		$handler->anonymize(new DocumentAnonymisationRequest(node: $scan, entities: self::ENTITIES));

		$verification = $handler->getLastVerification();
		$this->assertSame('clean', $verification['verdict'] ?? null, 'The burned copy carries a verdict, not none.');
		$this->assertTrue($verification['mayBePublished'] ?? false);
		$this->assertNotSame([], $verification['routesChecked'] ?? []);
	}//end testABurnedScanIsVerifiedForTheValuesOfItsRegions()

	public function testTheBurnedFindingsAreMarkedAnonymised(): void {
		$this->decidedRegion(page: 1);
		$this->relations->method('findEntitiesForFile')->willReturn(
			[['relation_id' => 7, 'entity_id' => 3, 'confidence' => 0.9, 'entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen']]
		);
		$this->relations->expects($this->once())
			->method('markAsAnonymizedWithPlaceholders')
			->with($this->greaterThan(0), ['3' => '[PERSON]']);

		$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage()));
	}//end testTheBurnedFindingsAreMarkedAnonymised()

	public function testABurnedScanWithoutATextValueIsNotCalledClean(): void {
		$this->decidedRegion(page: 1);
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$handler = $this->pdfHandler();

		$scan = $this->pdfNode(PdfImageFixture::onePage(PdfImageFixture::jpegImage()));
		$handler->anonymize(new DocumentAnonymisationRequest(node: $scan, entities: self::ENTITIES));

		$this->assertSame('unverifiable', $handler->getLastVerification()['verdict'] ?? null, 'With nothing to look for, no verdict passes.');
	}//end testABurnedScanWithoutATextValueIsNotCalledClean()

	/**
	 * The scan's metadata chunk carries these OCR words.
	 *
	 * @param list<array<string, mixed>> $words The words.
	 *
	 * @return void
	 */
	private function ocrWordsOnTheScan(array $words): void {
		$metadata = new Chunk();
		$metadata->setId(900);
		$metadata->setChunkIndex(-1);
		$metadata->setPositionReference(['type' => 'metadata', 'ocrWords' => $words]);
		$this->chunkReader = $this->createMock(ChunkSourceReaderInterface::class);
		$this->chunkReader->method('findBySource')->willReturn([$metadata]);
	}//end ocrWordsOnTheScan()

	public function testAScannedPdfWithoutDecidedRegionsIsStillRefusedForItsMissingTextLayer(): void {
		$this->decidedRegion(page: null);

		try {
			$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage()));
			$this->fail('A scan with nothing decided must not be reported as anonymised.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_TEXT_LAYER_MISSING, $e->getReason());
		}

		$this->assertNull($this->output);
	}//end testAScannedPdfWithoutDecidedRegionsIsStillRefusedForItsMissingTextLayer()

	public function testAPdfRegionThatCannotBeBurnedDeletesTheTextOutput(): void {
		$this->decidedRegion(page: 4);

		try {
			$this->anonymise(PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Geachte Jan Jansen'));
			$this->fail('A region on a page the PDF does not have must be refused.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString('scan.pdf could not be redacted', $e->getMessage());
		}

		$this->assertTrue($this->outputDeleted, 'No half-redacted _anonymized copy is left behind.');
	}//end testAPdfRegionThatCannotBeBurnedDeletesTheTextOutput()
}//end class
