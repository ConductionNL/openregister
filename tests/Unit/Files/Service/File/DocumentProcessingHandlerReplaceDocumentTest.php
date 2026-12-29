<?php

/**
 * DocumentProcessingHandlerReplaceDocumentTest
 *
 * Direct tests of DocumentProcessingHandler::replaceDocument(): the route a
 * replacement run takes by extension, and the plain-text route's output.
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
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingPlatform;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\DocumentReplacement;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

/**
 * Runs given to {@see DocumentProcessingHandler::replaceDocument()}.
 */
class DocumentProcessingHandlerReplaceDocumentTest extends TestCase {

	/**
	 * Files the parent folder was asked to write.
	 *
	 * @var list<array{path: string, content: mixed}>
	 */
	private array $written = [];

	/**
	 * Outputs the parent folder was asked to delete.
	 *
	 * @var list<string>
	 */
	private array $deleted = [];

	/**
	 * Build a handler with mocked collaborators.
	 *
	 * @return DocumentProcessingHandler
	 */
	private function handler(): DocumentProcessingHandler {
		return new DocumentProcessingHandler(
			platform: new DocumentProcessingPlatform(
				rootFolder: $this->createMock(IRootFolder::class),
				userSession: $this->createMock(IUserSession::class),
				l10n: null
			),
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapper::class), reads: $this->createMock(EntityRelationRedactionReadsInterface::class),
				sanitizer: $this->createMock(OfficeDocumentSanitizer::class),
				records: new DocumentRedactionRecords(
					anonymisationLogs: $this->createMock(AnonymisationLogMapper::class)
				)
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end handler()

	/**
	 * A source file in a folder that records what is written and deleted.
	 *
	 * @param string $name Source file name.
	 * @param string $content Source bytes.
	 * @param list<string> $existing Names already in the folder.
	 *
	 * @return File
	 */
	private function source(string $name, string $content, array $existing = []): File {
		$output = $this->createMock(File::class);
		$output->method('getPath')->willReturn('/out');

		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(static fn (string $path): bool => in_array($path, $existing, true));
		$folder->method('get')->willReturnCallback(
			function (string $path) {
				$old = $this->createMock(File::class);
				$old->method('delete')->willReturnCallback(
					function () use ($path): void {
						$this->deleted[] = $path;
					}
				);
				return $old;
			}
		);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, $content = null) use ($output) {
				$this->written[] = ['path' => $path, 'content' => $content];
				return $output;
			}
		);

		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getPath')->willReturn('/' . $name);
		$file->method('getContent')->willReturn($content);
		$file->method('getParent')->willReturn($folder);
		return $file;
	}//end source()

	/**
	 * A text file: every replacement applied case-insensitively, written under the output name.
	 *
	 * @return void
	 */
	public function testTextFileIsReplacedCaseInsensitively(): void {
		$job = new DocumentReplacement(
			node: $this->source('brief.txt', 'Jan Jansen woont in UTRECHT. jan jansen belt.'),
			replacements: ['jan jansen' => '[PERSON: 1]', 'Utrecht' => '[LOCATION: 1]'],
			outputName: 'brief_replaced.txt'
		);

		$result = $this->handler()->replaceDocument(job: $job);

		$this->assertSame('/out', $result->getPath());
		$this->assertSame(
			[['path' => 'brief_replaced.txt', 'content' => '[PERSON: 1] woont in [LOCATION: 1]. [PERSON: 1] belt.']],
			$this->written
		);
		$this->assertSame([], $this->deleted);
	}//end testTextFileIsReplacedCaseInsensitively()

	/**
	 * Replacements run in order, so a later one sees what an earlier one wrote.
	 *
	 * @return void
	 */
	public function testReplacementsRunInOrder(): void {
		$job = new DocumentReplacement(node: $this->source('a.md', 'abc'), replacements: ['a' => 'b', 'b' => 'c'], outputName: 'out.md');

		$this->handler()->replaceDocument(job: $job);

		$this->assertSame('ccc', $this->written[0]['content']);
	}//end testReplacementsRunInOrder()

	/**
	 * A numeric key (PHP turns '123456782' into an int key) is still replaced as text.
	 *
	 * @return void
	 */
	public function testNumericKeyIsReplaced(): void {
		$job = new DocumentReplacement(
			node: $this->source('a.csv', 'bsn,123456782'),
			replacements: ['123456782' => '[BSN: 1]'],
			outputName: 'out.csv'
		);

		$this->handler()->replaceDocument(job: $job);

		$this->assertSame('bsn,[BSN: 1]', $this->written[0]['content']);
	}//end testNumericKeyIsReplaced()

	/**
	 * An output left by an earlier run is deleted before the new one is written.
	 *
	 * @return void
	 */
	public function testExistingOutputIsDeletedFirst(): void {
		$job = new DocumentReplacement(
			node: $this->source('a.txt', 'x', existing: ['a_replaced.txt']),
			replacements: ['x' => 'y'],
			outputName: 'a_replaced.txt'
		);

		$this->handler()->replaceDocument(job: $job);

		$this->assertSame(['a_replaced.txt'], $this->deleted);
		$this->assertSame([['path' => 'a_replaced.txt', 'content' => 'y']], $this->written);
	}//end testExistingOutputIsDeletedFirst()

	/**
	 * A file without an extension takes the plain-text route.
	 *
	 * @return void
	 */
	public function testNoExtensionIsText(): void {
		$job = new DocumentReplacement(node: $this->source('README', 'Jan'), replacements: ['jan' => 'X'], outputName: 'README_replaced');

		$this->handler()->replaceDocument(job: $job);

		$this->assertSame('X', $this->written[0]['content']);
	}//end testNoExtensionIsText()

	/**
	 * Word and PDF names, in any letter case.
	 *
	 * @return array<string, array{string}>
	 */
	public static function binaryNames(): array {
		return [
			'docx' => ['brief.docx'],
			'DOCX' => ['brief.DOCX'],
			'doc' => ['brief.doc'],
			'pdf' => ['brief.pdf'],
			'Pdf' => ['brief.Pdf'],
		];
	}//end binaryNames()

	/**
	 * Word and PDF names never take the plain-text route: plain-text bytes
	 * under such a name are not string-replaced and written.
	 *
	 * @param string $name Source name.
	 *
	 * @return void
	 */
	#[DataProvider('binaryNames')]
	public function testWordAndPdfNeverTakeTheTextRoute(string $name): void {
		$job = new DocumentReplacement(node: $this->source($name, 'Jan Jansen'), replacements: ['Jan Jansen' => 'X'], outputName: 'out');

		try {
			$this->handler()->replaceDocument(job: $job);
		} catch (Throwable) {
			// The Word and PDF routes refuse bytes that are not a Word or PDF document.
		}

		$this->assertNotContains(['path' => 'out', 'content' => 'X'], $this->written);
	}//end testWordAndPdfNeverTakeTheTextRoute()
	/**
	 * An e-mail message never takes the raw-text path: refused, nothing written (openregister#2730).
	 *
	 * @return void
	 */
	public function testAnEmailMessageIsRefusedAndNothingIsWritten(): void {
		$job = new DocumentReplacement(
			node: $this->source('bericht.eml', "Content-Transfer-Encoding: base64\r\n\r\nSmFuIGRlIFZyaWVz"),
			replacements: ['Jan de Vries' => '[PERSON: 1]'],
			outputName: 'bericht_anonymized.eml'
		);

		try {
			$this->handler()->replaceDocument(job: $job);
			$this->fail('An e-mail message must be refused.');
		} catch (\Exception $e) {
			$this->assertStringContainsString('anonymizeEmlStructured', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testAnEmailMessageIsRefusedAndNothingIsWritten()
}//end class
