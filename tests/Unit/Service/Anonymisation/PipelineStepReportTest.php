<?php

/**
 * Every content-altering step of the anonymisation pipeline reports its state,
 * and every anonymisation run records each step's outcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Controller\AnonymisationPipelineController;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\File\PipelineStepImplementers;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use OCA\OpenRegister\Files\Service\File\SanitizationResult;
use OCA\OpenRegister\Files\Service\File\Sanitizer\SanitizerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\ContentPipelineReport;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\ContentPipelineReport::class)]
#[CoversClass(\OCA\OpenRegister\Controller\AnonymisationPipelineController::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler::class)]
#[CoversClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\PipelineStepImplementers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\BackendState::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentReplacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationReport::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationResult::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\WordReplacementRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocxTextMatch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocxTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\MaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderText::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeMediaBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionOutputMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[UsesTrait(\OCA\OpenRegister\Db\TypedFieldsJsonTrait::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationRunRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\DossierFiles::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\WordDocumentReplacement::class)]
final class PipelineStepReportTest extends TestCase {
	private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

	/**
	 * The directories whose classes alter a document's content.
	 *
	 * @var list<string>
	 */
	private const STEP_DIRS = [
		'lib/Files/Service/File/Sanitizer',
		'lib/Files/Service/File/Pdf',
	];

	/**
	 * The report over a backend with entity recognition on or off.
	 *
	 * @param bool $recognitionEnabled Whether entity recognition is enabled.
	 *
	 * @return ContentPipelineReport
	 */
	private function report(bool $recognitionEnabled): ContentPipelineReport {
		$backend = $this->createMock(AnonymisationBackendServiceInterface::class);
		$backend->method('getState')->willReturn(new BackendState($recognitionEnabled, 'presidio', 'presidio', []));

		return new ContentPipelineReport(backend: $backend, steps: new PipelineSteps());
	}//end report()

	/**
	 * Every registered step has a report entry, and every sanitiser or replacer class is a registered step.
	 *
	 * @return void
	 */
	public function testEveryRegisteredStepHasAReportEntry(): void {
		$reported = array_column($this->report(recognitionEnabled: true)->report(), 'step');
		$this->assertSame(
			['anonymiser', 'pdf-text-replacer', 'pdf-metadata-sanitiser', 'docx-sanitiser', 'odt-sanitiser', 'xlsx-sanitiser', 'pptx-sanitiser', 'image-burner'],
			$reported
		);

		$steps = new PipelineSteps();
		$implementers = new PipelineStepImplementers();
		$root = dirname(__DIR__, 4);
		$found = 0;
		foreach (self::STEP_DIRS as $dir) {
			foreach (glob($root . '/' . $dir . '/*.php') as $file) {
				$class = $this->contentStepClass(file: $file);
				if ($class === null) {
					continue;
				}

				$found++;
				$step = $implementers->stepImplementedBy(class: $class);
				$this->assertNotNull($step, $class . ' alters document content but is no registered pipeline step');
				$this->assertContains($step, $reported, 'step ' . $step . ' has no report entry');
			}
		}

		// The DOCX and ODT sanitisers, the PDF text replacer and the PDF metadata sanitiser.
		$this->assertGreaterThanOrEqual(4, $found);

		// The image seam's burner paints into pixels: it is a step too, for the standalone image types and the images inside PDF, DOCX and ODT.
		$this->assertSame('image-burner', $implementers->stepImplementedBy(class: \OCA\OpenRegister\Service\File\ImageBurner::class));
		$this->assertSame(
			[
				'image/png',
				'image/jpeg',
				'image/tiff',
				'image/webp',
				'application/pdf',
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'application/vnd.oasis.opendocument.text',
			],
			$steps->mimeTypes(step: 'image-burner')
		);
	}//end testEveryRegisteredStepHasAReportEntry()

	/**
	 * A switched-off step reports off and names the setting; a step without a switch is always-on.
	 *
	 * @return void
	 */
	public function testAnOffStepNamesItsSetting(): void {
		$entries = array_column($this->report(recognitionEnabled: false)->report(), null, 'step');

		$this->assertSame(['off', 'entityRecognitionEnabled'], [$entries['anonymiser']['state'], $entries['anonymiser']['setting']]);
		$this->assertSame(['always-on', null, ['application/pdf']], [$entries['pdf-metadata-sanitiser']['state'], $entries['pdf-metadata-sanitiser']['setting'], $entries['pdf-metadata-sanitiser']['appliesTo']]);
		$this->assertSame('PDF metadata sanitiser', $entries['pdf-metadata-sanitiser']['label']);

		$enabled = array_column($this->report(recognitionEnabled: true)->report(), null, 'step');
		$this->assertSame('on', $enabled['anonymiser']['state']);
	}//end testAnOffStepNamesItsSetting()

	/**
	 * A DOCX run through anonymize(): anonymiser and DOCX sanitiser ran, the PDF and ODT steps do not apply.
	 *
	 * @return void
	 */
	public function testARunRecordsEveryStepOutcome(): void {
		$fixture = dirname(__DIR__, 3) . '/Data/Word/word-structures.docx';
		$sanitised = tempnam(sys_get_temp_dir(), 'docx');
		copy($fixture, $sanitised);

		$sanitizer = $this->createMock(OfficeDocumentSanitizer::class);
		$sanitizer->method('isSanitizable')->willReturnCallback(static fn (string $mime): bool => $mime === self::DOCX);
		$sanitizer->expects($this->once())->method('sanitize')->with(17)->willReturn(new SanitizationResult(path: $sanitised, report: new SanitizationReport()));

		$logged = null;
		$logMapper = $this->createMock(AnonymisationLogMapper::class);
		$logMapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (AnonymisationLog $entity) use (&$logged): AnonymisationLog {
				$logged = $entity;
				return $entity;
			}
		);

		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(false);
		$folder->method('newFile')->willReturnCallback(fn (): File => $this->createMock(File::class));

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(17);
		$node->method('getName')->willReturn('word-structures.docx');
		$node->method('getPath')->willReturn('/word-structures.docx');
		$node->method('getMimeType')->willReturn(self::DOCX);
		$node->method('getParent')->willReturn($folder);
		$node->method('fopen')->willReturnCallback(static fn () => fopen($fixture, 'r'));
		$node->method('getContent')->willReturnCallback(static fn () => file_get_contents($fixture));

		$handler = new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->createMock(IRootFolder::class),
				userSession: $this->createMock(IUserSession::class),
				l10n: null
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				sanitizer: $sanitizer,
				records: new DocumentRedactionRecords(
					anonymisationLogs: $logMapper
				)
			),
			logger: $this->createMock(LoggerInterface::class)
		);

		$handler->anonymize(new DocumentAnonymisationRequest(
			node: $node,
			entities: [['text' => 'Jan Jansen', 'entityType' => 'PERSON', 'key' => 'p1']]
		));
		@unlink($sanitised);

		$this->assertInstanceOf(AnonymisationLog::class, $logged);
		$this->assertSame(
			[
				'anonymiser' => ['outcome' => 'ran'],
				'pdf-text-replacer' => ['outcome' => 'not-applicable'],
				'pdf-metadata-sanitiser' => ['outcome' => 'not-applicable'],
				'docx-sanitiser' => ['outcome' => 'ran'],
				'odt-sanitiser' => ['outcome' => 'not-applicable'],
				'xlsx-sanitiser' => ['outcome' => 'not-applicable'],
				'pptx-sanitiser' => ['outcome' => 'not-applicable'],
				'image-burner' => ['outcome' => 'skipped', 'reason' => 'the step did not run for this file'],
			],
			$logged->getStepsArray()
		);
		$this->assertSame($logged->getStepsArray(), $logged->jsonSerialize()['steps']);
	}//end testARunRecordsEveryStepOutcome()

	/**
	 * A step that applies but did not run is skipped, with the reason.
	 *
	 * @return void
	 */
	public function testAnApplicableStepThatDidNotRunIsSkipped(): void {
		$outcomes = (new PipelineSteps())->outcomes(ran: ['anonymiser', 'pdf-text-replacer'], mimeType: 'application/pdf');

		$this->assertSame(['outcome' => 'skipped', 'reason' => 'the step did not run for this file'], $outcomes['pdf-metadata-sanitiser']);
		$this->assertSame(['outcome' => 'ran'], $outcomes['pdf-text-replacer']);
		$this->assertSame(['outcome' => 'not-applicable'], $outcomes['docx-sanitiser']);
	}//end testAnApplicableStepThatDidNotRunIsSkipped()

	/**
	 * The admin route answers the report to an admin and 403 to anyone else.
	 *
	 * @return void
	 */
	public function testTheRouteIsAdminOnly(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('jan')->willReturnOnConsecutiveCalls(false, true);

		$controller = new AnonymisationPipelineController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			groupManager: $groups,
			report: $this->report(recognitionEnabled: true)
		);

		$refused = $controller->index();
		$this->assertSame(
			[403, ['error' => 'Administrator privileges are required to read the anonymisation pipeline']],
			[$refused->getStatus(), $refused->getData()]
		);

		$answered = $controller->index();
		$this->assertSame(200, $answered->getStatus());
		$this->assertSame('anonymiser', $answered->getData()['steps'][0]['step']);
		$this->assertCount(8, $answered->getData()['steps']);
	}//end testTheRouteIsAdminOnly()

	/**
	 * The class in a file when it alters content: a sanitiser strategy, or a PDF sanitiser or replacer.
	 *
	 * @param string $file The PHP file.
	 *
	 * @return string|null
	 */
	private function contentStepClass(string $file): ?string {
		$source = (string)file_get_contents($file);
		if (preg_match('/^namespace\s+([^;]+);/m', $source, $ns) !== 1
			|| preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/m', $source, $cls) !== 1
		) {
			return null;
		}

		$class = $ns[1] . '\\' . $cls[1];
		if (class_exists($class) === false || (new ReflectionClass($class))->isAbstract() === true) {
			return null;
		}

		if (is_subclass_of($class, SanitizerInterface::class) === true
			|| preg_match('/(Sanitizer|TextReplacer)$/', $cls[1]) === 1
		) {
			return $class;
		}

		return null;
	}//end contentStepClass()
}//end class
