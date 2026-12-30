<?php

/**
 * Tests for TextExtractionService::reextractFile(): a file is extracted again even when its chunks are up to date.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Tests\Unit\Service\Support\TextExtractionServiceFactory;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Throwable;

#[CoversClass(TextExtractionService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Db\FileSourceOrder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\ExtractionSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\FileExtractionOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\SourceStamp::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ExtractionCeiling::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionAnalysis::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionObjects::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionReaders::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionStorage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtractionService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Db\ChunkRelationCarryOver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\DocumentChunker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ChunkOwnership::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ChunkSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\OpenedFile::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\SourceText::class)]
final class TextExtractionReextractFileTest extends TestCase {

	private FileMapperInterface&MockObject $fileMapper;

	private ChunkMapper&MockObject $chunkMapper;

	private AppSettingsInterface&MockObject $settings;

	protected function setUp(): void {
		$this->fileMapper = $this->createMock(FileMapperInterface::class);
		$this->chunkMapper = $this->createMock(ChunkMapper::class);
		$this->settings = $this->createMock(AppSettingsInterface::class);
	}

	private function service(): TextExtractionService {
		return TextExtractionServiceFactory::create(
			$this->fileMapper,
			$this->chunkMapper,
			$this->createMock(IRootFolder::class),
			$this->createMock(IDBConnection::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(MagicMapperInterface::class),
			$this->createMock(SchemaMapperInterface::class),
			$this->createMock(RegisterMapperInterface::class),
			$this->createMock(EntityRecognitionHandler::class),
			$this->settings,
			$this->createMock(RiskLevelService::class),
			$this->createMock(EmlParser::class),
			$this->createMock(SpreadsheetExtractor::class),
			$this->createMock(PdfExtractor::class),
			$this->createMock(WordExtractor::class)
		);
	}

	public function testAnUpToDateFileIsLeftAloneByAnOrdinaryExtraction(): void {
		$this->fileMapper->method('getFile')->with(91)->willReturn(['fileid' => 91, 'mtime' => 100, 'size' => 10, 'mimetype' => 'text/plain']);
		$this->chunkMapper->expects($this->once())->method('getLatestUpdatedTimestamp')->with('file', 91)->willReturn(200);
		$this->settings->expects($this->never())->method($this->anything());

		$this->service()->extractFile(91);
	}

	public function testAReextractionIgnoresUpToDateChunksAndGoesOnToExtract(): void {
		$this->fileMapper->method('getFile')->with(91)->willReturn(['fileid' => 91, 'mtime' => 100, 'size' => 10, 'mimetype' => 'text/plain']);
		$this->chunkMapper->expects($this->never())->method('getLatestUpdatedTimestamp');
		// Past the up-to-date check the extraction opens the file; the empty
		// root folder stops it there, which proves it did not return early.
		$stopped = null;
		try {
			$this->service()->reextractFile(91);
		} catch (Throwable $thrown) {
			$stopped = $thrown;
		}

		$this->assertNotNull($stopped);
		$this->assertSame('File not found in Nextcloud file system', $stopped->getMessage());
	}

	public function testAReextractionOfAMissingFileSaysSo(): void {
		$this->fileMapper->method('getFile')->willReturn(null);

		$this->expectException(NotFoundException::class);
		$this->service()->reextractFile(404);
	}
	public function testAFileAboveTheCeilingKeepsOnlyItsMetadataChunkAndIsNeverOpened(): void {
		$this->fileMapper->method('getFile')->with(91)->willReturn(
			['fileid' => 91, 'mtime' => 100, 'size' => ExtractionCeiling::DEFAULT_BYTES + 1, 'mimetype' => 'text/plain', 'owner' => 'alice']
		);
		$this->chunkMapper->method('getLatestUpdatedTimestamp')->willReturn(null);
		$this->chunkMapper->method('findBySource')->willReturn([]);
		$this->chunkMapper->expects($this->once())->method('deleteBySource')->with('file', 91);
		$stored = [];
		$this->chunkMapper->method('insert')->willReturnCallback(
			static function (Chunk $chunk) use (&$stored): Chunk {
				$stored[] = $chunk;
				return $chunk;
			}
		);

		// The root folder is a bare mock: opening the file would throw, so a return proves it stayed closed.
		$this->service()->extractFile(91);

		$this->assertCount(1, $stored);
		$this->assertSame(-1, $stored[0]->getChunkIndex());
		$this->assertSame(91, $stored[0]->getSourceId());
		$this->assertStringContainsString(ExtractionCeiling::SKIPPED_TOO_LARGE, $stored[0]->getTextContent());
	}
}
