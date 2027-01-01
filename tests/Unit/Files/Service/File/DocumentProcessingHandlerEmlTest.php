<?php

/**
 * DocumentProcessingHandlerEmlTest
 *
 * Direct tests of DocumentProcessingHandler::anonymizeEmlStructured(): the
 * refusals, the shared replacement map over body and headers, and the Word /
 * PDF attachments materialised beside the message and removed again.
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
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use DateTimeImmutable;
use Exception;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlBody;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use ZipArchive;

/**
 * Runs given to {@see DocumentProcessingHandler::anonymizeEmlStructured()}.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentReplacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocxTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocxTextMatch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\MaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\EmlRedactor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderText::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
#[UsesClass(\OCA\OpenRegister\Exception\PdfAnonymisationException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\DossierFiles::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\EmlAttachmentRedactions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\WordDocumentReplacement::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisationRunRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\PdfInputProbe::class)]
class DocumentProcessingHandlerEmlTest extends TestCase {

	private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	/**
	 * Files the message's folder was asked to write, by name.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Names of the temporary files that were deleted.
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var EntityRelationMapper&MockObject */
	private EntityRelationMapper $relations;

	/** @var AnonymisationLogMapper&MockObject */
	private AnonymisationLogMapper $logs;

	/**
	 * Set up the shared collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->relations = $this->createMock(EntityRelationMapper::class);
		$this->logs = $this->createMock(AnonymisationLogMapper::class);
	}//end setUp()

	/**
	 * Build a handler with the given e-mail parser.
	 *
	 * @param EmlParser|null $parser The parser, or none.
	 *
	 * @return DocumentProcessingHandler
	 */
	private function handler(?EmlParser $parser): DocumentProcessingHandler {
		return new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->createMock(IRootFolder::class),
				userSession: $this->createMock(IUserSession::class),
				l10n: null
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->relations,
				sanitizer: $this->createMock(OfficeDocumentSanitizer::class),
				records: new DocumentRedactionRecords(
					anonymisationLogs: $this->logs
				),
				formats: new DocumentRedactionFormats(
					emlParser: $parser
				)
			),
			logger: $this->logger
		);
	}//end handler()

	/**
	 * A minimal Word document whose body is one paragraph.
	 *
	 * @param string $text The paragraph text.
	 *
	 * @return string The DOCX bytes.
	 */
	private static function docx(string $text): string {
		$path = tempnam(sys_get_temp_dir(), 'emldocx');
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		$zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
		$zip->addFromString(
			'word/document.xml',
			'<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="' . self::W . '"><w:body><w:p><w:r><w:t>'
			. $text . '</w:t></w:r></w:p></w:body></w:document>'
		);
		$zip->close();
		$bytes = (string)file_get_contents($path);
		unlink($path);

		return $bytes;
	}//end docx()

	/**
	 * The body text of DOCX bytes.
	 *
	 * @param string $bytes The DOCX bytes.
	 *
	 * @return string
	 */
	private static function docxBody(string $bytes): string {
		$path = tempnam(sys_get_temp_dir(), 'emldocx');
		file_put_contents($path, $bytes);
		$zip = new ZipArchive();
		$zip->open($path);
		$xml = (string)$zip->getFromName('word/document.xml');
		$zip->close();
		unlink($path);

		return strip_tags($xml);
	}//end docxBody()

	/**
	 * A node in the message's folder that reads back the bytes it was written with.
	 *
	 * @param string $name        Its name.
	 * @param string $content     Its bytes.
	 * @param bool   $deleteFails Whether removing it throws.
	 *
	 * @return File
	 */
	private function writtenNode(string $name, string $content, bool $deleteFails): File {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn($name);
		$node->method('getPath')->willReturn('/' . $name);
		$node->method('getContent')->willReturn($content);
		$node->method('fopen')->willReturnCallback(
			static function () use ($content) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, $content);
				rewind($stream);
				return $stream;
			}
		);
		$node->method('delete')->willReturnCallback(
			function () use ($name, $deleteFails): void {
				if ($deleteFails === true) {
					throw new RuntimeException('locked');
				}

				$this->deleted[] = $name;
			}
		);

		return $node;
	}//end writtenNode()

	/**
	 * The e-mail message node, in a folder that records what is written.
	 *
	 * @param bool $deleteFails Whether removing a temporary file throws.
	 *
	 * @return File
	 */
	private function message(bool $deleteFails = false): File {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturn(false);
		$message = $this->createMock(File::class);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, $content = null) use ($deleteFails, $message) {
				if (is_resource($content) === true) {
					$content = (string)stream_get_contents($content);
				}

				$this->written[$path] = (string)$content;
				$node = $this->writtenNode(name: $path, content: (string)$content, deleteFails: $deleteFails);
				$node->method('getParent')->willReturn($message->getParent());
				return $node;
			}
		);

		$message->method('getId')->willReturn(42);
		$message->method('getName')->willReturn('mail.eml');
		$message->method('getPath')->willReturn('/mail.eml');
		$message->method('getMimeType')->willReturn('message/rfc822');
		$message->method('getParent')->willReturn($folder);

		return $message;
	}//end message()

	/**
	 * A parser that hands back a fixed structure for the message.
	 *
	 * @param list<EmlAttachment> $attachments The message's attachments.
	 *
	 * @return EmlParser
	 */
	private function parser(array $attachments): EmlParser {
		$parser = $this->createMock(EmlParser::class);
		$parser->expects($this->once())->method('parse')->willReturn(
			new EmlStructure(
				[
					'from' => 'Jan de Vries <jan@example.org>',
					'to' => ['Piet <piet@example.org>'],
					'cc' => [],
					'replyTo' => '',
					'subject' => 'Zaak van Jan de Vries',
					'date' => new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
				],
				new EmlBody('Bel Jan de Vries.', null),
				$attachments
			)
		);

		return $parser;
	}//end parser()

	/**
	 * The detected entities of the message.
	 *
	 * @return list<array{text: string, entityType: string}>
	 */
	private static function entities(): array {
		return [['text' => 'Jan de Vries', 'entityType' => 'PERSON']];
	}//end entities()

	/**
	 * Without an e-mail parser the run is refused before anything is read.
	 *
	 * @return void
	 */
	public function testWithoutAParserTheRunIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('E-mail anonymisation needs the e-mail parser, which is not available.');

		$this->handler(parser: null)->anonymizeEmlStructured(
			new DocumentAnonymisationRequest(node: $this->message(), entities: self::entities())
		);
	}//end testWithoutAParserTheRunIsRefused()

	/**
	 * A folder is not a message.
	 *
	 * @return void
	 */
	public function testAFolderIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Node must be a file');

		$this->handler(parser: $this->createMock(EmlParser::class))->anonymizeEmlStructured(
			new DocumentAnonymisationRequest(node: $this->createMock(Folder::class), entities: self::entities())
		);
	}//end testAFolderIsRefused()

	/**
	 * Body, headers and an unnamed Word attachment share one map; temporaries are removed and the run is logged.
	 *
	 * @return void
	 */
	public function testBodyHeadersAndAWordAttachmentAreRedacted(): void {
		$attachment = new EmlAttachment(new EmlAttachmentFile('', 'application/msword', self::docx('Brief aan Jan de Vries')), false, null, null);
		$this->relations->expects($this->once())->method('markAsAnonymizedWithPlaceholders')->with(42, $this->isArray());
		$this->logs->expects($this->once())->method('insert')->with(
			$this->callback(
				static fn (AnonymisationLog $log): bool => $log->getFileId() === 42 && $log->getReplacements() === 1
			)
		);

		$result = $this->handler(parser: $this->parser([$attachment]))->anonymizeEmlStructured(
			new DocumentAnonymisationRequest(node: $this->message(), entities: self::entities())
		);

		$this->assertSame(1, preg_match('/^Bel (\\[PERSON: [^\\]]+\\])\\.$/', (string)$result->body->plain, $match));
		$placeholder = $match[1];
		$this->assertSame('Zaak van ' . $placeholder, $result->headers['subject']);
		$this->assertFalse($result->attachments[0]->unsupported);
		$redacted = (string)$result->attachments[0]->redactedContent;
		$this->assertStringContainsString('Brief aan ' . $placeholder, self::docxBody($redacted));
		$this->assertStringNotContainsString('Jan de Vries', self::docxBody($redacted));

		// The source is written with a .docx extension (derived from the Word MIME type) and both temporaries go.
		$names = array_keys($this->written);
		$this->assertCount(2, $names);
		$this->assertMatchesRegularExpression('/^\.eml-attachment-42-0-[0-9a-f]{8}\.docx$/', $names[0]);
		$this->assertSame(substr($names[0], 0, -5) . '_anonymized.docx', $names[1]);
		$this->assertSame([$names[1], $names[0]], $this->deleted);
	}//end testBodyHeadersAndAWordAttachmentAreRedacted()

	/**
	 * An unnamed non-Word attachment is treated as a PDF; a failed redaction drops it and a failed removal is logged.
	 *
	 * @return void
	 */
	public function testAnUnnamedAttachmentIsTreatedAsAPdfAndAFailedRemovalIsLogged(): void {
		$attachment = new EmlAttachment(new EmlAttachmentFile('', 'application/pdf', 'not a pdf Jan de Vries'), false, null, null);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$result = $this->handler(parser: $this->parser([$attachment]))->anonymizeEmlStructured(
			new DocumentAnonymisationRequest(node: $this->message(deleteFails: true), entities: self::entities())
		);

		$this->assertTrue($result->attachments[0]->unsupported);
		$this->assertNull($result->attachments[0]->redactedContent);
		$names = array_keys($this->written);
		$this->assertMatchesRegularExpression('/^\.eml-attachment-42-0-[0-9a-f]{8}\.pdf$/', $names[0]);
		$this->assertContains('[DocumentProcessingHandler] A temporary attachment file could not be removed', $warnings);
		$this->assertSame([], $this->deleted);
	}//end testAnUnnamedAttachmentIsTreatedAsAPdfAndAFailedRemovalIsLogged()

	/**
	 * Nothing to replace: the run is logged but the file is not marked anonymised.
	 *
	 * @return void
	 */
	public function testWithoutReplacementsTheFileIsNotMarked(): void {
		$this->relations->expects($this->never())->method('markAsAnonymizedWithPlaceholders');
		$this->logs->expects($this->once())->method('insert');

		$result = $this->handler(parser: $this->parser([]))->anonymizeEmlStructured(
			new DocumentAnonymisationRequest(node: $this->message(), entities: [])
		);

		$this->assertSame('Bel Jan de Vries.', $result->body->plain);
	}//end testWithoutReplacementsTheFileIsNotMarked()
	/**
	 * A node whose MIME type cannot be read is judged by its extension.
	 *
	 * @return void
	 */
	public function testAnUnreadableMimeTypeFallsBackToTheExtension(): void {
		$eml = $this->createMock(File::class);
		$eml->method('getMimeType')->willThrowException(new RuntimeException('gone'));
		$eml->method('getName')->willReturn('Bericht.EML');
		$txt = $this->createMock(File::class);
		$txt->method('getMimeType')->willThrowException(new RuntimeException('gone'));
		$txt->method('getName')->willReturn('bericht.txt');

		$this->assertTrue(DocumentProcessingHandler::isEmlNode($eml));
		$this->assertFalse(DocumentProcessingHandler::isEmlNode($txt));
	}//end testAnUnreadableMimeTypeFallsBackToTheExtension()
}//end class
