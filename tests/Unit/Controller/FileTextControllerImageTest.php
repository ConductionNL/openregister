<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Controller\FileTextController;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FileTextControllerFactory;
use OCA\OpenRegister\Tests\Unit\Service\File\PdfAnonymiseHarness;
use OCA\OpenRegister\Tests\Unit\Service\File\PdfImageFixture;
use OCP\AppFramework\Http;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * `POST /api/files/{id}/anonymize` burns a PDF's decided image regions through the seam.
 *
 * The controller, the file service's anonymisation and the handler are real;
 * only the file lookup, the caller's (non-admin) session, the relation rows and
 * the storage are doubles.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
 */
#[CoversClass(\OCA\OpenRegister\Files\Controller\FileTextController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\PdfAnonymisationException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextDomain::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextMappers::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentReplacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\MaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\FileService::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentAnonymization::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeMediaBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfPageBlanker::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\ExtractedText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\StructurePreservation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Anonymisation\RedactionRegionCutter::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileExtractionOptions::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationPlanner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessScopes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextEndpoints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ManualEntityEndpoint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\PdfAnonymisationFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\BurnedFindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\DossierFiles::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PdfInputProbe::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\StoredRegionReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationRunRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataObjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\PdfTextLineWidths::class)]
final class FileTextControllerImageTest extends TestCase {
	use PdfAnonymiseHarness;

	protected function setUp(): void {
		$this->startHarness();
	}//end setUp()

	private function controller(string $pdf): FileTextController {
		$fileService = $this->getMockBuilder(FileService::class)->disableOriginalConstructor()->onlyMethods(['getFileById'])->getMock();
		$fileService->method('getFileById')->willReturn($this->pdfNode($pdf));
		(new ReflectionProperty(FileService::class, 'documentProcessingHandler'))->setValue($fileService, $this->pdfHandler());
		$this->relations->method('findEntitiesForAnonymization')->willReturn([['entity_value' => 'Jan Jansen', 'entity_type' => 'PERSON']]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$this->createMock(Node::class)]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		return FileTextControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(TextExtractionService::class),
			$fileService,
			$this->relations,
			$this->createMock(LoggerInterface::class),
			$this->createMock(ManualEntityService::class),
			$session,
			$rootFolder,
			$this->createMock(IGroupManager::class)
		);
	}//end controller()

	public function testAScannedPdfWithAnOcrLocatedNameIsBurnedAndAnswered(): void {
		$this->decidedRegion(page: 1);

		$response = $this->controller(PdfImageFixture::onePage(PdfImageFixture::jpegImage()))->anonymizeFile(17);

		$this->assertSame(Http::STATUS_OK, $response->getStatus(), 'A scan is not refused for its missing text layer when it has decided regions.');
		$this->assertTrue($response->getData()['success']);
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]));
	}//end testAScannedPdfWithAnOcrLocatedNameIsBurnedAndAnswered()

	public function testATextPdfIsReplacedAndBurnedInOneOutput(): void {
		$this->decidedRegion(page: 1);

		$response = $this->controller(PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Geachte Jan Jansen'))->anonymizeFile(17);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['complete']);
		$this->assertStringNotContainsString('Jan Jansen', (string)$this->output);
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($this->outputSamples(), 3, [0, 0, 15, 15]));
	}//end testATextPdfIsReplacedAndBurnedInOneOutput()

	public function testAScanWithoutDecidedRegionsStillAnswersTheMissingTextLayer(): void {
		$this->decidedRegion(page: null);

		$response = $this->controller(PdfImageFixture::onePage(PdfImageFixture::jpegImage()))->anonymizeFile(17);

		$this->assertSame(422, $response->getStatus());
		$this->assertNull($this->output);
	}//end testAScanWithoutDecidedRegionsStillAnswersTheMissingTextLayer()
}//end class
