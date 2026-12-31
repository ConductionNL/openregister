<?php

/**
 * DocumentProcessingHandler branches no other unit test executes: unreadable
 * copies and sources, the dossier folder fallbacks and nested walk, the
 * presentation sanitiser step, an encrypted PDF, metadata sanitiser failures
 * and the unmaskable-field report.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter;
use OCA\OpenRegister\Files\Service\File\AnonymisationRunRecord;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DossierFiles;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\DocumentReplacement;
use OCA\OpenRegister\Files\Service\File\WordDocumentReplacement;
use OCA\OpenRegister\Files\Service\File\OfficeContainerReplacement;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer;
use OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use ZipArchive;

class DocumentProcessingHandlerUnrunBranchesTest extends TestCase {

	private IRootFolder&MockObject $rootFolder;

	private DocumentProcessingHandler $handler;

	protected function setUp(): void {
		parent::setUp();
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->handler = new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->rootFolder,
				userSession: $this->createMock(IUserSession::class),
				l10n: null
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				sanitizer: $this->createMock(OfficeDocumentSanitizer::class)
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * The handler's dossier lookup, over the same root folder.
	 */
	private function dossierFiles(): DossierFiles {
		return new DossierFiles(rootFolder: $this->rootFolder);
	}//end dossierFiles()

	/**
	 * The Word replacement over a clearer that deletes an existing output.
	 */
	private function words(): WordDocumentReplacement {
		return new WordDocumentReplacement(removeExistingOutput: static function (DocumentReplacement $job): void {
			$folder = $job->node->getParent();
			if ($folder->nodeExists($job->outputName) === true) {
				$folder->get($job->outputName)->delete();
			}
		}, logger: new NullLogger());
	}//end words()

	/**
	 * Call one private method of the handler.
	 */
	/**
	 * The Office container replacement over a no-op output clearer.
	 */
	private function containers(): OfficeContainerReplacement {
		return new OfficeContainerReplacement(removeExistingOutput: static function (DocumentReplacement $job): void {
			$folder = $job->node->getParent();
			if ($folder->nodeExists($job->outputName) === true) {
				$folder->get($job->outputName)->delete();
			}
		}, logger: new \Psr\Log\NullLogger());
	}//end containers()

	private function call(string $name, array $args): mixed {
		return (new ReflectionMethod(DocumentProcessingHandler::class, $name))->invokeArgs($this->handler, $args);
	}//end call()

	/**
	 * A file node whose content cannot be read.
	 */
	private function unreadableFile(string $name='copy.txt'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn(9);
		$file->method('getContent')->willThrowException(new Exception('locked'));

		return $file;
	}//end unreadableFile()

	/**
	 * A file node with an id.
	 */
	private function fileWithId(int $id): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);

		return $file;
	}//end fileWithId()

	/**
	 * A minimal PDF whose trailer names an /Encrypt dictionary.
	 */
	private static function encryptedPdf(): string {
		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [] /Count 0 >>',
			'<< /Filter /Standard /V 1 /R 2 /O (x) /U (y) /P -4 >>',
		];
		$pdf = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
		}

		$xref = strlen($pdf);
		$pdf .= "xref\n0 4\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		return $pdf . "trailer\n<< /Size 4 /Root 1 0 R /Encrypt 3 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
	}//end encryptedPdf()

	public function testACopyThatCannotBeReadBackIsVerifiedAsEmpty(): void {
		$this->call('verifyWrittenCopy', [$this->unreadableFile(), ['Jan Jansen' => '[PERSON]']]);

		$verification = $this->handler->getLastVerification();
		$this->assertSame('unverifiable', $verification['verdict']);
		$this->assertFalse($verification['mayBePublished']);
	}//end testACopyThatCannotBeReadBackIsVerifiedAsEmpty()

	public function testAPdfThatCannotBeReadCountsAsHavingText(): void {
		$this->assertTrue($this->call('hasTextLayer', [$this->unreadableFile('scan.pdf')]));
	}//end testAPdfThatCannotBeReadCountsAsHavingText()

	public function testWithoutAnImageServiceNoImageIsBurned(): void {
		$source = $this->createMock(File::class);
		$source->expects($this->never())->method('getMimeType');
		$output = $this->createMock(File::class);
		$output->expects($this->never())->method('getContent');

		$this->call('burnEmbeddedImages', [$source, $output]);
	}//end testWithoutAnImageServiceNoImageIsBurned()

	public function testWithoutADossierFolderEachDocumentNumbersOnItsOwn(): void {
		$node = $this->createMock(File::class);
		$node->method('getParent')->willThrowException(new NotFoundException('no parent'));

		$this->assertEquals(PlaceholderIdTranslator::perDocument(), $this->call('recomputeFileTranslator', [$node, null]));
	}//end testWithoutADossierFolderEachDocumentNumbersOnItsOwn()

	public function testAFolderIdThatCannotBeLookedUpFallsBackToTheParentFolder(): void {
		$parent = $this->createMock(Folder::class);
		$node = $this->createMock(File::class);
		$node->method('getParent')->willReturn($parent);
		$this->rootFolder->expects($this->once())->method('getById')->with(12)->willThrowException(new RuntimeException('db down'));

		$this->assertSame($parent, $this->dossierFiles()->folderFor($node, ' 12 '));
	}//end testAFolderIdThatCannotBeLookedUpFallsBackToTheParentFolder()

	public function testTheDossierWalkIncludesTheFilesOfSubFolders(): void {
		$sub = $this->createMock(Folder::class);
		$sub->method('getDirectoryListing')->willReturn([$this->fileWithId(31), $this->fileWithId(0)]);
		$dossier = $this->createMock(Folder::class);
		$dossier->method('getDirectoryListing')->willReturn([$sub, $this->fileWithId(30)]);

		$this->assertSame([31, 30], $this->dossierFiles()->fileIdsIn($dossier));
	}//end testTheDossierWalkIncludesTheFilesOfSubFolders()

	public function testAFolderThatCannotBeListedKeepsWhatWasFound(): void {
		$broken = $this->createMock(Folder::class);
		$broken->method('getDirectoryListing')->willThrowException(new NotFoundException('gone'));
		$dossier = $this->createMock(Folder::class);
		$dossier->method('getDirectoryListing')->willReturn([$this->fileWithId(40), $broken, $this->fileWithId(41)]);

		$this->assertSame([40, 41], $this->dossierFiles()->fileIdsIn($dossier));
		$this->assertSame([], $this->dossierFiles()->fileIdsIn($broken));
	}//end testAFolderThatCannotBeListedKeepsWhatWasFound()

	public function testTheLoggedMimeTypeIsEmptyForAFolderOrAFailedLookup(): void {
		$this->assertSame('', $this->call('logMimeType', [$this->createMock(Folder::class)]));

		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willThrowException(new NotFoundException('gone'));
		$this->assertSame('', $this->call('logMimeType', [$file]));
	}//end testTheLoggedMimeTypeIsEmptyForAFolderOrAFailedLookup()

	public function testAPresentationIsLoggedUnderThePresentationSanitiser(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('application/vnd.openxmlformats-officedocument.presentationml.presentation');

		$this->assertSame(PipelineSteps::PPTX_SANITISER, $this->call('sanitiserStep', [$file]));
	}//end testAPresentationIsLoggedUnderThePresentationSanitiser()

	public function testADocumentThatCannotBeOpenedIsNotCopied(): void {
		$node = $this->createMock(File::class);
		$node->method('fopen')->willReturn(false);
		$target = tempnam(sys_get_temp_dir(), 'or_copy_');

		try {
			(new ReflectionMethod(WordDocumentReplacement::class, 'copyNodeTo'))->invoke($this->words(), $node, $target);
			$this->fail('An unopenable document must not be copied.');
		} catch (Exception $e) {
			$this->assertSame('Failed to open the document for processing', $e->getMessage());
		} finally {
			unlink($target);
		}
	}//end testADocumentThatCannotBeOpenedIsNotCopied()

	public function testAnEncryptedPdfIsRefusedAsEncrypted(): void {
		try {
			(new \OCA\OpenRegister\Files\Service\File\PdfInputProbe(logger: new \Psr\Log\NullLogger()))->extractText(content: self::encryptedPdf());
			$this->fail('An encrypted PDF must be refused.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_ENCRYPTED_PDF, $e->getReason());
			$this->assertSame('PDF is encrypted; decryption is out of scope (v1)', $e->getMessage());
		}
	}//end testAnEncryptedPdfIsRefusedAsEncrypted()

	public function testASanitiserRefusalIsPassedOnUnchanged(): void {
		$refusal = new PdfAnonymisationException(reason: PdfAnonymisationException::REASON_ENCRYPTED_PDF, message: 'refused');
		$replacer = $this->createMock(PdfTextReplacer::class);
		$replacer->method('sanitizeMetadata')->willThrowException($refusal);

		try {
			$this->call('sanitizePdfMetadata', [static fn (): string => $replacer->sanitizeMetadata(pdfBytes: '%PDF', mask: null)]);
			$this->fail('The refusal must surface.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame($refusal, $e);
		}
	}//end testASanitiserRefusalIsPassedOnUnchanged()

	public function testAnyOtherSanitiserFailureBecomesAnInternalError(): void {
		$cause = new RuntimeException('parser broke');
		$replacer = $this->createMock(PdfTextReplacer::class);
		$replacer->method('sanitizeMetadata')->willThrowException($cause);

		try {
			$this->call('sanitizePdfMetadata', [static fn (): string => $replacer->sanitizeMetadata(pdfBytes: '%PDF', mask: null)]);
			$this->fail('The failure must surface.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAnyOtherSanitiserFailureBecomesAnInternalError()

	public function testUnmaskableMetadataFieldsAreNamedInTheReport(): void {
		$mask = new MetadataMask(substitutions: ['Jan' => '[PERSON]']);
		$this->call('reportUnmaskablePdfFields', [$mask]);
		$this->assertNull($this->handler->getLastSanitizationReport());

		$mask->noteUnmaskable(field: 'Keywords', reason: 'not a string');
		$this->call('reportUnmaskablePdfFields', [$mask]);

		$this->assertSame(
			[['field' => 'Keywords', 'reason' => 'not a string']],
			$this->handler->getLastSanitizationReport()->jsonSerialize()['unmaskableFields']
		);
	}//end testUnmaskableMetadataFieldsAreNamedInTheReport()

	/**
	 * A sanitised source that cannot be copied stops the Word run before any edit.
	 */
	public function testAWordRunWhoseSanitisedSourceCannotBeCopiedFails(): void {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn('brief.docx');
		$node->expects($this->never())->method('getParent');
		$job = (new DocumentReplacement(node: $node, replacements: ['Jan' => '[PERSON: 1]'], outputName: 'brief_anonymized.docx'))
			->withSanitizedSource(sys_get_temp_dir() . '/cov5-missing-' . bin2hex(random_bytes(4)) . '/clean.docx');

		set_error_handler(static fn (): bool => true);
		try {
			$this->expectException(Exception::class);
			$this->expectExceptionMessage('Failed to copy sanitised source for processing');
			$this->words()->replace(job: $job);
		} finally {
			restore_error_handler();
		}
	}//end testAWordRunWhoseSanitisedSourceCannotBeCopiedFails()

	/**
	 * A redacted attachment whose output has no string content yields no bytes; both temporaries are removed.
	 */
	public function testARedactedAttachmentWithoutReadableOutputYieldsNothing(): void {
		$folder = $this->createMock(Folder::class);
		$source = $this->createMock(File::class);
		$source->method('getName')->willReturn('notes.txt');
		$source->method('getContent')->willReturn('Jan woont hier');
		$source->method('getParent')->willReturn($folder);
		$source->expects($this->once())->method('delete');
		$output = $this->createMock(File::class);
		$output->method('getContent')->willReturn(null);
		$output->expects($this->once())->method('delete');
		$folder->method('nodeExists')->willReturn(false);
		$folder->expects($this->exactly(2))->method('newFile')
			->willReturnCallback(static function (string $path, $content) use ($source, $output): File {
				if (str_ends_with($path, '_anonymized.txt') === true) {
					TestCase::assertSame('[PERSON: 1] woont hier', $content);
					return $output;
				}

				TestCase::assertSame('Jan woont hier', $content);
				return $source;
			});
		$message = $this->createMock(File::class);
		$message->method('getId')->willReturn(12);
		$message->method('getParent')->willReturn($folder);
		$attachment = new EmlAttachment(
			file: new EmlAttachmentFile(filename: 'notes.txt', mimeType: 'text/plain', content: 'Jan woont hier'),
			isInline: false,
			contentId: null,
			nestedEml: null
		);

		$redactions = new \OCA\OpenRegister\Files\Service\File\EmlAttachmentRedactions(
			replaceDocument: fn ($job) => $this->handler->replaceDocument(job: $job),
			logger: new \Psr\Log\NullLogger()
		);

		$this->assertNull($redactions->redactBytes(message: $message, attachment: $attachment, replacements: ['Jan' => '[PERSON: 1]'], index: 0));
	}//end testARedactedAttachmentWithoutReadableOutputYieldsNothing()

	/**
	 * A sanitised container that cannot be reopened for upload fails the run
	 * after its text parts were rewritten, before any file is written.
	 */
	public function testAnOfficeContainerThatCannotBeReadBackFails(): void {
		$path = tempnam(sys_get_temp_dir(), 'cov5_odt_');
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('content.xml', '<text>Jan woont hier</text>');
		$zip->close();

		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(false);
		$folder->expects($this->never())->method('newFile');
		$node = $this->createMock(File::class);
		$node->method('getParent')->willReturn($folder);
		$job = (new DocumentReplacement(node: $node, replacements: ['Jan' => '[PERSON: 1]'], outputName: 'brief_anonymized.odt'))
			->withSanitizedSource($path);
		FunctionShadow::override(
			'fopen',
			static fn (array $args, callable $real): mixed => $args[0] === $path ? false : $real(...$args)
		);

		try {
			$this->containers()->replace(job: $job);
			$this->fail('An unreadable container must not be written.');
		} catch (Exception $e) {
			$this->assertSame('Failed to read sanitised Office container', $e->getMessage());
			$zip->open($path, ZipArchive::RDONLY);
			$this->assertSame('<text>[PERSON: 1] woont hier</text>', $zip->getFromName('content.xml'));
			$zip->close();
		} finally {
			unlink($path);
		}
	}//end testAnOfficeContainerThatCannotBeReadBackFails()

	/**
	 * A text part the container cannot read (here: encrypted) is skipped and
	 * left as it was; the readable parts are still rewritten.
	 */
	public function testAnUnreadableContainerPartIsSkipped(): void {
		$path = tempnam(sys_get_temp_dir(), 'n3_odt_');
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('styles.xml', '<style>Jan</style>');
		$zip->setEncryptionName('styles.xml', ZipArchive::EM_AES_256, 'secret');
		$zip->addFromString('content.xml', '<text>Jan woont hier</text>');
		$zip->close();

		try {
			$zip->open($path);
			(new \ReflectionMethod(OfficeContainerReplacement::class, 'replaceInContainerParts'))->invoke($this->containers(), $zip, ['Jan' => '[PERSON: 1]']);
			$zip->close();

			$zip->open($path, ZipArchive::RDONLY);
			$this->assertSame('<text>[PERSON: 1] woont hier</text>', $zip->getFromName('content.xml'));
			$this->assertFalse($zip->getFromName('styles.xml'));
			$zip->setPassword('secret');
			$this->assertSame('<style>Jan</style>', $zip->getFromName('styles.xml'));
			$zip->close();
		} finally {
			unlink($path);
		}
	}//end testAnUnreadableContainerPartIsSkipped()

	/**
	 * Without a temporary file the Word run stops before it touches the document.
	 */
	public function testAWordRunWithoutATemporaryFileFails(): void {
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): bool => false);
		$node = $this->createMock(File::class);
		$node->expects($this->never())->method('fopen');
		$node->expects($this->never())->method('getParent');
		$job = new DocumentReplacement(node: $node, replacements: ['Jan' => '[PERSON: 1]'], outputName: 'brief_anonymized.docx');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Failed to create temporary file');
		$this->words()->replace(job: $job);
	}//end testAWordRunWithoutATemporaryFileFails()

	/**
	 * Put a run's profile on a log row through the writer's private run-records step.
	 *
	 * @param AnonymisationLog          $entity  The log row.
	 * @param array<string, mixed>|null $profile The run's redaction profile.
	 *
	 * @return void
	 */
	private function setRunRecords(AnonymisationLog $entity, ?array $profile): void {
		$writer = new AnonymisationLogWriter(
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				sanitizer: $this->createMock(OfficeDocumentSanitizer::class)
			),
			logger: new NullLogger()
		);

		(new ReflectionMethod(AnonymisationLogWriter::class, 'setRunRecords'))
			->invoke($writer, $entity, new AnonymisationRunRecord(fileId: 0, mimeType: '', replacements: 0, profile: $profile));
	}//end setRunRecords()

	/**
	 * The run's profile goes on the log row as JSON, without its mask forms.
	 */
	public function testTheRunProfileIsRecordedWithoutItsMaskForms(): void {
		$entity = new AnonymisationLog();

		$this->setRunRecords(entity: $entity, profile: ['slug' => 'woo', 'chosenBy' => 'user', 'maskForms' => ['IBAN' => 'last4']]);

		$this->assertSame(expected: '{"slug":"woo","chosenBy":"user"}', actual: $entity->getProfile());
		$this->assertNull(actual: $entity->getVerification());
	}//end testTheRunProfileIsRecordedWithoutItsMaskForms()

	/**
	 * A profile that cannot be encoded is left off the log row.
	 */
	public function testAProfileThatCannotBeEncodedIsLeftOff(): void {
		FunctionShadow::override('json_encode', static fn (array $args, callable $real): bool => false);
		$entity = new AnonymisationLog();

		$this->setRunRecords(entity: $entity, profile: ['slug' => 'woo']);

		$this->assertNull(actual: $entity->getProfile());
	}//end testAProfileThatCannotBeEncodedIsLeftOff()
}//end class
