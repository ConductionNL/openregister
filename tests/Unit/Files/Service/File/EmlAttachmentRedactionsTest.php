<?php

/**
 * EmlAttachmentRedactionsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\DocumentReplacement;
use OCA\OpenRegister\Files\Service\File\EmlAttachmentRedactions;
use OCA\OpenRegister\Files\Service\File\EmlRedactor;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachment;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentFile;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests how an e-mail attachment is materialised, redacted and cleaned up.
 */
class EmlAttachmentRedactionsTest extends TestCase {

	/**
	 * Build an attachment.
	 *
	 * @param string $filename The attachment's file name.
	 * @param string $mimeType The attachment's MIME type.
	 *
	 * @return EmlAttachment
	 */
	private function attachment(string $filename, string $mimeType): EmlAttachment {
		return new EmlAttachment(
			file: new EmlAttachmentFile(filename: $filename, mimeType: $mimeType, content: 'bytes'),
			isInline: false,
			contentId: null,
			nestedEml: null
		);
	}//end attachment()

	/**
	 * Build a message whose folder records the names of the files created beside it.
	 *
	 * @param array<int, string> $created Receives the created file names.
	 * @param File               $source  The file the folder hands back.
	 *
	 * @return File
	 */
	private function message(array &$created, File $source): File {
		$folder = $this->createMock(Folder::class);
		$folder->method('newFile')->willReturnCallback(
			function (string $name) use (&$created, $source): File {
				$created[] = $name;
				return $source;
			}
		);
		$message = $this->createMock(File::class);
		$message->method('getId')->willReturn(12);
		$message->method('getParent')->willReturn($folder);

		return $message;
	}//end message()

	/**
	 * The attachment keeps its own extension, is redacted and both temporary files are removed.
	 *
	 * @return void
	 */
	public function testRedactsUnderItsOwnExtensionAndRemovesTheTemporaryFiles(): void {
		$source = $this->createMock(File::class);
		$source->expects($this->once())->method('delete');
		$output = $this->createMock(File::class);
		$output->method('getContent')->willReturn('redacted');
		$output->expects($this->once())->method('delete');
		$created = [];
		$job     = null;

		$redactions = new EmlAttachmentRedactions(
			replaceDocument: function (DocumentReplacement $given) use (&$job, $output): File {
				$job = $given;
				return $output;
			},
			logger: $this->createMock(LoggerInterface::class)
		);

		$bytes = $redactions->redactBytes(
			message: $this->message($created, $source),
			attachment: $this->attachment('notes.TXT', 'text/plain'),
			replacements: ['Jan' => '[PERSON: 1]'],
			index: 2
		);

		$this->assertSame('redacted', $bytes);
		$this->assertMatchesRegularExpression('/^\.eml-attachment-12-2-[0-9a-f]{8}\.txt$/', $created[0]);
		$this->assertStringEndsWith('_anonymized.txt', $job->outputName);
		$this->assertTrue($job->isStrict());
	}//end testRedactsUnderItsOwnExtensionAndRemovesTheTemporaryFiles()

	/**
	 * Without an extension a Word type becomes docx and anything else pdf.
	 *
	 * @return void
	 */
	public function testAnExtensionlessAttachmentFallsBackToDocxOrPdf(): void {
		$names = [];
		foreach ([['scan', 'application/pdf'], ['letter', 'application/msword']] as [$filename, $mime]) {
			$created = [];
			$output  = $this->createMock(File::class);
			$output->method('getContent')->willReturn('x');
			$redactions = new EmlAttachmentRedactions(
				replaceDocument: fn (DocumentReplacement $job): File => $output,
				logger: $this->createMock(LoggerInterface::class)
			);

			$redactions->redactBytes(
				message: $this->message($created, $this->createMock(File::class)),
				attachment: $this->attachment($filename, $mime),
				replacements: [],
				index: 0
			);
			$names[] = pathinfo($created[0], PATHINFO_EXTENSION);
		}

		$this->assertSame(['pdf', 'docx'], $names);
	}//end testAnExtensionlessAttachmentFallsBackToDocxOrPdf()

	/**
	 * A temporary file that cannot be removed is logged, not thrown, and the bytes still come back.
	 *
	 * @return void
	 */
	public function testAFailingCleanupIsLoggedAndTheBytesStillReturn(): void {
		$source = $this->createMock(File::class);
		$source->method('delete')->willThrowException(new \RuntimeException('locked'));
		$output = $this->createMock(File::class);
		$output->method('getContent')->willReturn('redacted');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$created = [];

		$redactions = new EmlAttachmentRedactions(replaceDocument: fn (DocumentReplacement $job): File => $output, logger: $logger);

		$this->assertSame(
			'redacted',
			$redactions->redactBytes(
				message: $this->message($created, $source),
				attachment: $this->attachment('a.pdf', 'application/pdf'),
				replacements: [],
				index: 1
			)
		);
	}//end testAFailingCleanupIsLoggedAndTheBytesStillReturn()

	/**
	 * The redactor for a message is an EmlRedactor.
	 *
	 * @return void
	 */
	public function testRedactorForAMessageIsAnEmlRedactor(): void {
		$redactions = new EmlAttachmentRedactions(
			replaceDocument: fn (DocumentReplacement $job): File => $this->createMock(File::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertInstanceOf(EmlRedactor::class, $redactions->redactorFor(message: $this->createMock(File::class), replacements: []));
	}//end testRedactorForAMessageIsAnEmlRedactor()

}//end class
