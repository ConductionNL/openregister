<?php

declare(strict_types=1);

/**
 * WordExtractor Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\OpenRegister\Files\Service\File\Office\ConversionManagerConverter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Unit tests for WordExtractor.
 *
 * Garbage bytes under a genuine docx/doc MIME type exercise the degrade-to-null
 * path a malformed real document takes. The MIME/extension to reader mapping
 * is checked through reflection. Real documents are covered by
 * {@see WordExtractorGoldenTest}.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\WordTextReader::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OoxmlPackage::class)]
class WordExtractorTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private WordExtractor $extractor;

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->extractor = new WordExtractor(logger: $this->logger);
	}

	/**
	 * Build a mock Nextcloud File returning the given bytes/MIME/name.
	 *
	 * @param string $content Raw file content.
	 * @param string $mime MIME type.
	 * @param string $name File name.
	 *
	 * @return File&MockObject
	 */
	private function mockFile(string $content, string $mime, string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn($content);
		$file->method('getMimeType')->willReturn($mime);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn(303);

		return $file;
	}

	/**
	 * Invoke the private resolveWordReader() method via reflection.
	 *
	 * @param string $mimeType MIME type argument.
	 * @param string $fileName File name argument.
	 *
	 * @return string
	 */
	private function invokeResolveWordReader(string $mimeType, string $fileName): string {
		$ref = new ReflectionMethod(WordExtractor::class, 'resolveWordReader');
		$ref->setAccessible(true);

		return $ref->invoke($this->extractor, $mimeType, $fileName);
	}

	/**
	 * @return void
	 */
	public function testResolveWordReaderDocxMime(): void {
		$result = $this->invokeResolveWordReader(
			mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			fileName: 'anything.bin'
		);

		$this->assertSame('Word2007', $result);
	}

	/**
	 * @return void
	 */
	public function testResolveWordReaderDocMime(): void {
		$result = $this->invokeResolveWordReader(mimeType: 'application/msword', fileName: 'anything.bin');

		$this->assertSame('MsDoc', $result);
	}

	/**
	 * @return void
	 */
	public function testResolveWordReaderOdtMime(): void {
		$result = $this->invokeResolveWordReader(
			mimeType: 'application/vnd.oasis.opendocument.text',
			fileName: 'anything.bin'
		);

		$this->assertSame('ODText', $result);
	}

	/**
	 * @return void
	 */
	public function testResolveWordReaderFallsBackToDocxExtension(): void {
		$result = $this->invokeResolveWordReader(mimeType: 'application/octet-stream', fileName: 'report.docx');

		$this->assertSame('Word2007', $result);
	}

	/**
	 * @return void
	 */
	public function testResolveWordReaderFallsBackToDocExtension(): void {
		$result = $this->invokeResolveWordReader(mimeType: 'application/octet-stream', fileName: 'report.doc');

		$this->assertSame('MsDoc', $result);
	}

	/**
	 * @return void
	 */
	public function testResolveWordReaderFallsBackToOdtExtension(): void {
		$result = $this->invokeResolveWordReader(mimeType: 'application/octet-stream', fileName: 'report.odt');

		$this->assertSame('ODText', $result);
	}

	/**
	 * Unknown MIME and unknown/absent extension must default to Word2007.
	 *
	 * @return void
	 */
	public function testResolveWordReaderDefaultsToWord2007ForUnknown(): void {
		$result = $this->invokeResolveWordReader(mimeType: 'application/octet-stream', fileName: 'mystery-file');

		$this->assertSame('Word2007', $result);
	}

	/**
	 * Legacy binary .doc is not read: null, and a log line without document
	 * content (ADR-005).
	 *
	 * @return void
	 */
	public function testExtractReturnsNullForLegacyDoc(): void {
		$this->logger->expects($this->once())
			->method('info')
			->with($this->stringContains('[WordExtractor] Legacy binary .doc is not supported'), ['fileId' => 303]);

		$result = $this->extractor->extract(
			file: $this->mockFile(content: 'not a real ole/doc binary', mime: 'application/msword', name: 'garbage.doc')
		);

		$this->assertNull($result);
	}

	/**
	 * A docx-typed file that is not a zip package must likewise degrade to
	 * null instead of throwing.
	 *
	 * @return void
	 */
	public function testExtractReturnsNullOnUnreadableDocxContent(): void {
		$result = $this->extractor->extract(
			file: $this->mockFile(
				content: 'not a real docx zip container',
				mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				name: 'garbage.docx'
			)
		);

		$this->assertNull($result);
	}

	/**
	 * An unreadable DOCX holding personal data is null, is logged, and the log names only the file, reader and type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#requirement-failure-logs-must-not-contain-document-content-adr-005
	 */
	public function testAnUnreadablePackageIsLoggedWithoutItsContent(): void {
		$logged = [];
		foreach (['info', 'warning', 'error'] as $level) {
			$this->logger->method($level)->willReturnCallback(
				static function (string $message, array $context = []) use (&$logged, $level): void {
					$logged[] = [$level, $message, $context];
				}
			);
		}

		$result = $this->extractor->extract(
			file: $this->mockFile(
				content: 'Vertrouwelijk: J. de Vries, BSN 123456782',
				mime: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				name: 'besluit.docx'
			)
		);

		$this->assertNull($result);
		$this->assertCount(1, $logged, 'the failure is logged once');
		$this->assertSame(303, $logged[0][2]['fileId']);
		$this->assertSame('Word2007', $logged[0][2]['reader']);
		$serialised = json_encode($logged, JSON_THROW_ON_ERROR);
		foreach (['Vertrouwelijk', 'J. de Vries', '123456782'] as $content) {
			$this->assertStringNotContainsString($content, $serialised);
		}
	}

	/**
	 * A converter double for legacy .doc that converts to the given target.
	 *
	 * @param string|null $target `docx`, `txt`, or null when no provider converts .doc.
	 *
	 * @return ConversionManagerConverter&MockObject
	 */
	private function docConverter(?string $target): ConversionManagerConverter {
		$converter = $this->createMock(ConversionManagerConverter::class);
		$converter->method('legacyDocTarget')->willReturn($target);

		return $converter;
	}

	/**
	 * With a provider for .doc to DOCX, the .doc is converted and read as DOCX.
	 *
	 * @return void
	 */
	public function testLegacyDocIsConvertedToDocxAndRead(): void {
		$converter = $this->docConverter(target: 'docx');
		$converter->expects($this->once())->method('convertLegacyDoc')
			->with('doc bytes', 'docx')
			->willReturn((string)file_get_contents(dirname(__DIR__, 4) . '/Data/Word/word-structures.docx'));

		$text = (new WordExtractor(logger: $this->logger, officeConverter: $converter))->extract(
			file: $this->mockFile(content: 'doc bytes', mime: 'application/msword', name: 'oud.doc')
		);

		$this->assertStringContainsString('Besluit op aanvraag', (string)$text);
		$this->assertStringContainsString('Gemachtigde', (string)$text);
	}

	/**
	 * With only a provider for .doc to plain text, that text is returned.
	 *
	 * @return void
	 */
	public function testLegacyDocIsConvertedToText(): void {
		$converter = $this->docConverter(target: 'txt');
		$converter->method('convertLegacyDoc')->with('doc bytes', 'txt')->willReturn("Oud document\n");

		$text = (new WordExtractor(logger: $this->logger, officeConverter: $converter))->extract(
			file: $this->mockFile(content: 'doc bytes', mime: 'application/msword', name: 'oud.doc')
		);

		$this->assertSame("Oud document\n", $text);
	}

	/**
	 * Without a provider for .doc, nothing is converted and the result is null.
	 *
	 * @return void
	 */
	public function testLegacyDocWithoutProviderGivesNull(): void {
		$converter = $this->docConverter(target: null);
		$converter->expects($this->never())->method('convertLegacyDoc');
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('Legacy binary .doc is not supported'));

		$this->assertNull((new WordExtractor(logger: $this->logger, officeConverter: $converter))->extract(
			file: $this->mockFile(content: 'doc bytes', mime: 'application/msword', name: 'oud.doc')
		));
	}

	/**
	 * A failing conversion gives null and logs without document content.
	 *
	 * @return void
	 */
	public function testLegacyDocConversionFailureGivesNull(): void {
		$converter = $this->docConverter(target: 'docx');
		$converter->method('convertLegacyDoc')->willThrowException(new \RuntimeException('server down'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Word extraction failed'), $this->logicalNot($this->arrayHasKey('text')));

		$this->assertNull((new WordExtractor(logger: $this->logger, officeConverter: $converter))->extract(
			file: $this->mockFile(content: 'doc bytes', mime: 'application/msword', name: 'oud.doc')
		));
	}

	/**
	 * A file whose content cannot be read degrades to null and logs the failure.
	 *
	 * @return void
	 */
	public function testExtractReturnsNullWhenContentCannotBeRead(): void {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willThrowException(new \RuntimeException('storage gone'));
		$file->method('getMimeType')->willReturn('application/vnd.oasis.opendocument.text');
		$file->method('getName')->willReturn('gone.odt');
		$file->method('getId')->willReturn(304);

		$this->logger->expects($this->once())
			->method('error')
			->with($this->stringContains('[WordExtractor] Word extraction failed'));

		$this->assertNull($this->extractor->extract(file: $file));
	}
}//end class
