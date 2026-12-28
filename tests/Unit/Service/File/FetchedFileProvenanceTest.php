<?php

declare(strict_types=1);

/**
 * Unit tests for FetchedFileProvenance: where a fetched file came from is kept on the file.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\FetchedFile;
use OCA\OpenRegister\Service\File\FetchedFileProvenance;
use OCA\OpenRegister\Service\File\UrlFileSource;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The source URL, fetch time and checksum land in the file's metadata; a failed write is logged, not thrown.
 */
#[CoversClass(FetchedFileProvenance::class)]
class FetchedFileProvenanceTest extends TestCase {

	/**
	 * The three provenance keys are written and saved for the given file.
	 *
	 * @return void
	 */
	public function testTheThreeKeysAreSavedOnTheFile(): void {
		$metadata = $this->createMock(originalClassName: IFilesMetadata::class);
		$stored   = [];
		$metadata->method('setString')->willReturnCallback(
			static function (string $key, string $value) use (&$stored, $metadata): IFilesMetadata {
				$stored[$key] = $value;
				return $metadata;
			}
		);
		$manager = $this->createMock(originalClassName: IFilesMetadataManager::class);
		$manager->expects($this->once())->method('getMetadata')->with(7, true)->willReturn($metadata);
		$manager->expects($this->once())->method('saveMetadata')->with($metadata);

		$kept = (new FetchedFileProvenance(metadataManager: $manager, logger: $this->createMock(originalClassName: LoggerInterface::class)))
			->remember(fileId: 7, fetched: new FetchedFile('b', 'https://example.org/a.pdf', '2026-12-28T03:00:00+00:00', 'f00'));

		$this->assertTrue(condition: $kept);
		$this->assertSame(
			expected: [
				UrlFileSource::KEY_SOURCE_URL => 'https://example.org/a.pdf',
				UrlFileSource::KEY_FETCHED_AT => '2026-12-28T03:00:00+00:00',
				UrlFileSource::KEY_SHA256     => 'f00',
			],
			actual: $stored
		);
	}//end testTheThreeKeysAreSavedOnTheFile()

	/**
	 * A metadata store that fails answers false and logs the file id and error.
	 *
	 * @return void
	 */
	public function testAFailedSaveAnswersFalseAndLogs(): void {
		$manager = $this->createMock(originalClassName: IFilesMetadataManager::class);
		$manager->method('getMetadata')->willThrowException(new \RuntimeException('gone'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[UrlFileSource] Could not store where a fetched file came from',
			['fileId' => 7, 'error' => 'gone']
		);

		$this->assertFalse(
			condition: (new FetchedFileProvenance(metadataManager: $manager, logger: $logger))
				->remember(fileId: 7, fetched: new FetchedFile('b', 'https://example.org/a.pdf', 'now', 'f00'))
		);
	}//end testAFailedSaveAnswersFalseAndLogs()
}//end class
