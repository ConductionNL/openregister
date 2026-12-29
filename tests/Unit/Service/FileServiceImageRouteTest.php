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
 * @covers \OCA\OpenRegister\Service\FileService
 * @uses \OCA\OpenRegister\Service\Anonymisation\PipelineSteps
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionRegionCutter
 * @uses \OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore
 * @uses \OCA\OpenRegister\Service\File\DocumentAnonymization
 * @uses \OCA\OpenRegister\Service\File\ImageBurner
 * @uses \OCA\OpenRegister\Service\File\ImageRedactionService
 * @uses \OCA\OpenRegister\Service\File\ImageRegion
 * @uses \OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry
 * @uses \OCA\OpenRegister\Service\File\OcrWords
 * @uses \OCA\OpenRegister\Service\File\OfficeMediaBurner
 * @uses \OCA\OpenRegister\Service\File\PdfImageBurner
 * @uses \OCA\OpenRegister\Service\File\PdfPageBlanker
 * @uses \OCA\OpenRegister\Db\EntityRelation
 * @uses \OCA\OpenRegister\Db\GdprEntity
 * @uses \OCA\OpenRegister\Files\Db\AnonymisationLog
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentRedactionServices
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords
 * @uses \OCA\OpenRegister\Files\Service\File\DocumentReplacement
 * @uses \OCA\OpenRegister\Files\Service\File\MaskForm
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\ExtractedText
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfRedaction
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement
 * @uses \OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator
 * @uses \OCA\OpenRegister\Files\Service\File\PlaceholderLookup
 * @uses \OCA\OpenRegister\Files\Service\File\PlaceholderText
 * @uses \OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor
 * @uses \OCA\OpenRegister\Kernel\Contracts\StructurePreservation
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
 * @uses \OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard
 * @uses \OCA\OpenRegister\Service\File\PdfImageDecoder
 */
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
