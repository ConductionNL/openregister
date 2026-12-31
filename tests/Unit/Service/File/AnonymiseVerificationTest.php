<?php

/**
 * AnonymiseVerificationTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Controller\Support\AnonymizationReport;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use ReflectionProperty;
use ZipArchive;

/**
 * The verdict is taken on the bytes `FileService::anonymizeDocument()` wrote,
 * kept on the copy and on the run, and no log line carries a redacted value.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[CoversClass(\OCA\OpenRegister\Service\FileService::class)]
#[CoversClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionLeakRoute::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionPdfRouteReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionPackageRouteReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionRegionCutter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentReplacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocxTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\ExtractedText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\WordReplacementRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentAnonymization::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocxTextMatch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\MaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfMetadataSanitizer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\StructureMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\StructurePreservation::class)]
#[UsesClass(\OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
class AnonymiseVerificationTest extends TestCase {

	/**
	 * Output written per name.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Values written to the copy's metadata, by key.
	 *
	 * @var array<string, string>
	 */
	private array $metadata = [];

	/**
	 * The log rows inserted.
	 *
	 * @var list<AnonymisationLog>
	 */
	private array $logRows = [];

	/**
	 * Every log line, message and context, as JSON.
	 *
	 * @var list<string>
	 */
	private array $logLines = [];

	/**
	 * Temp files to remove.
	 *
	 * @var list<string>
	 */
	private array $tempPaths = [];

	protected function tearDown(): void {
		foreach ($this->tempPaths as $path) {
			if (file_exists($path) === true) {
				unlink($path);
			}
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A FileService whose document handler is real and whose collaborators record.
	 */
	private function fileService(): FileService {
		$mapper = $this->createMock(EntityRelationMapper::class);
		$mapper->method('findSkippedEntityValuesForFile')->willReturn([]);
		$mapper->method('findEntityIdsByValueForFile')->willReturn([]);

		$sanitizer = $this->createMock(OfficeDocumentSanitizer::class);
		$sanitizer->method('isSanitizable')->willReturn(false);

		$logMapper = $this->createMock(AnonymisationLogMapper::class);
		$logMapper->method('insert')->willReturnCallback(
			function (AnonymisationLog $entity): AnonymisationLog {
				$this->logRows[] = $entity;
				return $entity;
			}
		);

		$fileMetadata = $this->createMock(IFilesMetadata::class);
		$fileMetadata->method('setString')->willReturnCallback(
			function (string $key, string $value) use ($fileMetadata): IFilesMetadata {
				$this->metadata[$key] = $value;
				return $fileMetadata;
			}
		);
		$metadataManager = $this->createMock(IFilesMetadataManager::class);
		$metadataManager->method('getMetadata')->with(77, true)->willReturn($fileMetadata);

		$logger = $this->recordingLogger();

		$handler = new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->createMock(IRootFolder::class),
				userSession: $this->createMock(IUserSession::class),
				l10n: null
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $mapper,
				sanitizer: $sanitizer,
				records: new DocumentRedactionRecords(
					anonymisationLogs: $logMapper,
					verdicts: new RedactionVerdictStore(metadataManager: $metadataManager, logger: $logger)
				)
			),
			logger: $logger
		);

		$service = $this->getMockBuilder(FileService::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
		(new ReflectionProperty(FileService::class, 'documentProcessingHandler'))->setValue($service, $handler);

		return $service;
	}//end fileService()

	/**
	 * A logger that keeps every line it is given.
	 */
	private function recordingLogger(): AbstractLogger {
		$lines = &$this->logLines;
		return new class ($lines) extends AbstractLogger {
			/**
			 * @param list<string> $lines Where the lines go.
			 */
			public function __construct(private array &$lines) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				$this->lines[] = (string) json_encode(['level' => $level, 'message' => (string) $message, 'context' => $context]);
			}
		};
	}//end recordingLogger()

	/**
	 * A source file whose parent folder records what is written; the copy reads those bytes back.
	 */
	private function node(string $name, string $content, string $mime): File {
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(false);
		$parent->method('newFile')->willReturnCallback(
			function (string $path, $content = null): File {
				$this->written[$path] = is_resource($content) === true ? (string) stream_get_contents($content) : (string) $content;
				$out = $this->createMock(File::class);
				$out->method('getId')->willReturn(77);
				$out->method('getPath')->willReturn('/files/'.$path);
				$out->method('getName')->willReturn($path);
				$out->method('getContent')->willReturnCallback(fn (): string => $this->written[$path]);
				return $out;
			}
		);

		$path = (string) tempnam(sys_get_temp_dir(), 'or-verify-');
		file_put_contents($path, $content);
		$this->tempPaths[] = $path;

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(42);
		$node->method('getName')->willReturn($name);
		$node->method('getPath')->willReturn('/files/'.$name);
		$node->method('getMimeType')->willReturn($mime);
		$node->method('getContent')->willReturn($content);
		$node->method('fopen')->willReturnCallback(static fn () => fopen($path, 'r'));
		$node->method('getParent')->willReturn($parent);

		return $node;
	}//end node()

	/**
	 * A one-page DOCX whose body names Jan Jansen, and whose title too when asked.
	 */
	private function docx(string $title = 'Besluit'): string {
		$path = (string) tempnam(sys_get_temp_dir(), 'or-docx-');
		$this->tempPaths[] = $path;
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/></Types>');
		$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>');
		$zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Brief aan Jan Jansen over zijn aanvraag.</w:t></w:r></w:p></w:body></w:document>');
		$zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'.$title.'</dc:title></cp:coreProperties>');
		$zip->close();

		return (string) file_get_contents($path);
	}//end docx()

	/**
	 * A one-page PDF whose page names Jan Jansen.
	 */
	private static function pdf(): string {
		$stream = (string) gzcompress("BT\n/F1 12 Tf\n72 720 Td\n(Brief aan Jan Jansen) Tj\nET\n", 6);
		$objects = [
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			2 => '<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>',
			3 => '<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 612 792 ] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
			4 => '<< /Length '.strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream",
			5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			6 => '<< /Author (Piet Auteur) >>',
		];
		$pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf .= $oid." 0 obj\n".$body."\nendobj\n";
		}

		$xref = strlen($pdf);
		$pdf .= "xref\n0 7\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		return $pdf."trailer\n<< /Size 7 /Root 1 0 R /Info 6 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
	}//end pdf()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function formats(): array {
		return [
			'docx' => ['besluit.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx'],
			'pdf' => ['besluit.pdf', 'application/pdf', 'pdf'],
		];
	}//end formats()

	#[DataProvider('formats')]
	public function testTheVerdictIsTakenOnTheWrittenBytes(string $name, string $mime, string $mode): void {
		$content = $mode === 'pdf' ? self::pdf() : $this->docx();
		$service = $this->fileService();

		$service->anonymizeDocument(
			node: $this->node(name: $name, content: $content, mime: $mime),
			entities: [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]
		);

		$verification = $service->getLastVerification();
		$this->assertNotNull($verification);
		$this->assertSame('clean', $verification['verdict']);
		$this->assertTrue($verification['mayBePublished']);
		$this->assertSame($mode, $verification['outputMode']);
		$this->assertCount(7, $verification['routesChecked']);
		$this->assertSame([], $verification['findings']);

		// The same verdict is kept on the copy and on the run.
		$this->assertSame($verification, json_decode($this->metadata[RedactionVerdictStore::METADATA_KEY], true));
		$this->assertCount(1, $this->logRows);
		$this->assertSame($verification, $this->logRows[0]->getVerificationArray());
	}//end testTheVerdictIsTakenOnTheWrittenBytes()

	/**
	 * Scenario "no live text under the mark": the text extracted from the written PDF copy no longer
	 * holds the name, and the anonymise response carries `verification` with verdict `clean` and
	 * seven routes checked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#scenario-no-live-text-under-the-mark
	 */
	public function testNoLiveTextUnderTheMark(): void {
		$service   = $this->fileService();
		$source    = self::pdf();
		$extractor = new PdfExtractor(new NullLogger());
		$this->assertStringContainsString('Jan Jansen', $extractor->extractText($source), 'The fixture names the person before it is redacted.');

		$service->anonymizeDocument(
			node: $this->node(name: 'brief.pdf', content: $source, mime: 'application/pdf'),
			entities: [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]
		);

		$this->assertCount(1, $this->written);
		$copy = (string) reset($this->written);
		$this->assertStringNotContainsString('Jan Jansen', $extractor->extractText($copy));

		$report = new AnonymizationReport(fileService: $service, logger: new NullLogger());
		$ids    = ['original_file_id' => 77, 'anonymized_file_id' => 78, 'anonymized_path' => '/admin/files/brief_anonymized.pdf'];
		$data   = $report->response($report->responseData([[['text' => 'Jan Jansen']], null], $ids))->getData();

		$this->assertTrue($data['complete']);

		$this->assertSame('clean', $data['verification']['verdict']);
		$this->assertCount(7, $data['verification']['routesChecked']);
		$this->assertSame([], $data['verification']['findings']);
	}//end testNoLiveTextUnderTheMark()

	/**
	 * The DOCX title is not touched by the text pass, so the written copy still names the person there.
	 */
	public function testAValueLeftInTheWrittenCopyIsLeaking(): void {
		$service = $this->fileService();

		$service->anonymizeDocument(
			node: $this->node(name: 'besluit.docx', content: $this->docx(title: 'Besluit Jan Jansen'), mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
			entities: [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]
		);

		$verification = $service->getLastVerification();
		$this->assertSame('leaking', $verification['verdict']);
		$this->assertFalse($verification['mayBePublished']);
		$this->assertContains(['route' => 'exif', 'count' => 1], $verification['findings']);
	}//end testAValueLeftInTheWrittenCopyIsLeaking()

	public function testNoLogLineCarriesAValue(): void {
		$service = $this->fileService();

		$service->anonymizeDocument(
			node: $this->node(name: 'besluit.docx', content: $this->docx(title: 'Besluit Jan Jansen'), mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
			entities: [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]
		);

		$this->assertNotSame([], $this->logLines, 'the run logs');
		foreach ($this->logLines as $line) {
			$this->assertStringNotContainsStringIgnoringCase('jan jansen', $line);
		}

		$this->assertStringNotContainsStringIgnoringCase('jan jansen', (string) $this->logRows[0]->getVerification());
		$this->assertStringNotContainsStringIgnoringCase('jan jansen', $this->metadata[RedactionVerdictStore::METADATA_KEY]);
	}//end testNoLogLineCarriesAValue()
}//end class
