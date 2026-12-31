<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Tests\Unit\Service\File\PdfAnonymiseHarness;
use OCA\OpenRegister\Tests\Unit\Service\File\PdfImageFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;

/**
 * A caller of FileService::anonymizeDocument() gets the image regions burned too.
 *
 * opencatalogi's DocumentRedactor calls the service directly with the detected
 * entities rather than through `POST /api/files/{id}/anonymize`; both reach the
 * same handler, so both burn the decided regions in the output that replaces the text.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
 */
#[CoversClass(\OCA\OpenRegister\Service\FileService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Anonymisation\RedactionRegionCutter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentAnonymization::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeMediaBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfPageBlanker::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler::class)]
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
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationRunRecord::class)]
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
final class FileServiceImageRouteTest extends TestCase {
	use PdfAnonymiseHarness;

	protected function setUp(): void {
		$this->startHarness();
	}//end setUp()

	private function service(): FileService {
		$service = (new ReflectionClass(FileService::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(FileService::class, 'documentProcessingHandler'))->setValue($service, $this->pdfHandler());

		return $service;
	}//end service()

	private function text(): string {
		return (new PdfExtractor($this->createMock(LoggerInterface::class)))->extractText(pdfBytes: (string)$this->output);
	}//end text()

	public function testADirectServiceCallBurnsImageRegions(): void {
		$this->decidedRegion(page: 1);
		$node = $this->pdfNode(PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Geachte Jan Jansen'));

		$this->service()->anonymizeDocument(node: $node, entities: [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]);

		$this->assertStringNotContainsString('Jan Jansen', $this->text(), 'The text is replaced.');
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]), 'The region is burned in the same file.');
		$this->assertStringNotContainsString(PdfImageFixture::jpeg(), (string)$this->output);
	}//end testADirectServiceCallBurnsImageRegions()

	public function testTheReleasesPositionalEntityListBurnsTheRegionsToo(): void {
		$this->decidedRegion(page: 1);
		$node = $this->pdfNode(PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Geachte Jan Jansen'));

		$this->service()->anonymizeDocument($node, [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]);

		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]));
	}//end testTheReleasesPositionalEntityListBurnsTheRegionsToo()
}//end class
