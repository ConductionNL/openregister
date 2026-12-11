<?php

/**
 * The text extracted from a file can be read back (#4106).
 *
 * The chunks are produced by the service's own chunker, so the stitching is
 * tested against the overlap the extractor really writes, not a hand-made one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Tests\Unit\Service\Support\TextExtractionServiceFactory;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Files\Service\TextExtractionService
 * @uses \OCA\OpenRegister\Files\Db\Chunk
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\WordExtractor
 * @uses \OCA\OpenRegister\Files\Service\TextSplitPass
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Files\Service\ChunkSizing
 * @uses \OCA\OpenRegister\Files\Service\ChunkingPlan
 * @uses \OCA\OpenRegister\Files\Service\SplitLevel
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionAnalysis
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionObjects
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionReaders
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionSources
 * @uses \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionStorage
 * @uses   \OCA\OpenRegister\Files\Service\ChunkSizing
 * @uses   \OCA\OpenRegister\Files\Service\ChunkingPlan
 * @uses   \OCA\OpenRegister\Files\Service\SplitLevel
 * @uses   \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionAnalysis
 * @uses   \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionObjects
 * @uses   \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionReaders
 * @uses   \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionSources
 * @uses   \OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionStorage
 * @uses \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses \OCA\OpenRegister\Files\Db\FileSourceOrder
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 */
final class TextExtractionReadBackTest extends TestCase {

	private ChunkMapper&MockObject $chunks;

	private TextExtractionService $service;

	/**
	 * Build the real service over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$logger = $this->createMock(LoggerInterface::class);
		$this->chunks = $this->createMock(ChunkMapper::class);
		$this->service = TextExtractionServiceFactory::create(
			$this->createMock(FileMapper::class),
			$this->chunks,
			$this->createMock(IRootFolder::class),
			$this->createMock(IDBConnection::class),
			$logger,
			$this->createMock(MagicMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(EntityRecognitionHandler::class),
			$this->createMock(SettingsService::class),
			$this->createMock(RiskLevelService::class),
			$this->createMock(EmlParser::class),
			new SpreadsheetExtractor($logger),
			new PdfExtractor($logger),
			new WordExtractor($logger)
		);
	}//end setUp()

	/**
	 * A document of numbered paragraphs, long enough for several overlapping chunks.
	 *
	 * @return string
	 */
	private function document(): string {
		$paragraphs = [];
		for ($p = 1; $p <= 9; $p++) {
			$sentences = [];
			for ($s = 1; $s <= 7; $s++) {
				$sentences[] = sprintf('Paragraph %d sentence %d states a distinct fact about case %d.', $p, $s, ($p * 10 + $s));
			}

			$paragraphs[] = implode(' ', $sentences);
		}

		return implode("\n\n", $paragraphs);
	}//end document()

	/**
	 * Chunk the text with the service's own chunker and hydrate the rows the extractor stores.
	 *
	 * @param string $text     The text.
	 * @param string $strategy The chunking strategy.
	 *
	 * @return Chunk[]
	 */
	private function storedChunks(string $text, string $strategy): array {
		$mapped = (new ReflectionMethod(TextExtractionService::class, 'textToChunks'))->invoke(
			$this->service,
			['text' => $text, 'source_type' => 'file'],
			['chunk_size' => 1000, 'chunk_overlap' => 200, 'strategy' => $strategy]
		);
		$this->assertGreaterThan(2, count($mapped), 'The fixture must produce several chunks.');

		// The metadata chunk sorts first (chunk_index -1) and is not text.
		$metadata = new Chunk();
		$metadata->setChunkIndex(-1);
		$metadata->setTextContent('{"source_type":"file"}');
		$metadata->setPositionReference(['type' => 'metadata']);
		$rows = [$metadata];

		foreach ($mapped as $row) {
			$chunk = new Chunk();
			$chunk->setChunkIndex($row['chunk_index']);
			$chunk->setTextContent($row['text_content']);
			$chunk->setStartOffset((int)$row['start_offset']);
			$chunk->setEndOffset((int)$row['end_offset']);
			$chunk->setPositionReference($row['position_reference']);
			$rows[] = $chunk;
		}

		return $rows;
	}//end storedChunks()

	/**
	 * Whitespace-normalised text, since chunk boundaries do not keep the whitespace they were trimmed of.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function words(string $text): string {
		return trim((string)preg_replace('/\s+/', ' ', $text));
	}//end words()

	/**
	 * The recursive chunker the extractor uses reads back as the original text, once.
	 *
	 * @return void
	 */
	public function testRecursiveChunksReadBackAsTheOriginalText(): void {
		$text = $this->document();
		$this->chunks->method('findBySource')->with('file', 5)->willReturn($this->storedChunks($text, 'RECURSIVE_CHARACTER'));

		$this->assertSame($this->words($text), $this->words((string)$this->service->getExtractedText(fileId: 5)));
	}//end testRecursiveChunksReadBackAsTheOriginalText()

	/**
	 * The fixed-size chunker reads back as the original text, once.
	 *
	 * @return void
	 */
	public function testFixedSizeChunksReadBackAsTheOriginalText(): void {
		$text = $this->document();
		$this->chunks->method('findBySource')->willReturn($this->storedChunks($text, 'FIXED_SIZE'));

		$this->assertSame($this->words($text), $this->words((string)$this->service->getExtractedText(fileId: 5)));
	}//end testFixedSizeChunksReadBackAsTheOriginalText()

	/**
	 * A file with no chunks has no text to give.
	 *
	 * @return void
	 */
	public function testAFileWithoutChunksHasNoText(): void {
		$this->chunks->method('findBySource')->willReturn([]);

		$this->assertNull($this->service->getExtractedText(fileId: 5));
	}//end testAFileWithoutChunksHasNoText()

	/**
	 * The read counts the content chunks only and carries the latest time one was written.
	 *
	 * @return void
	 */
	public function testTheReadCountsContentChunksAndCarriesTheLatestWrite(): void {
		$metadata = new Chunk();
		$metadata->setChunkIndex(-1);
		$metadata->setTextContent('{"title":"x"}');
		$metadata->setPositionReference(['type' => 'metadata']);
		$metadata->setUpdatedAt(new \DateTime('2026-12-01T00:00:00+00:00'));
		$first = new Chunk();
		$first->setChunkIndex(0);
		$first->setTextContent('First part of the text.');
		$first->setUpdatedAt(new \DateTime('2026-11-02T08:00:00+00:00'));
		$second = new Chunk();
		$second->setChunkIndex(1);
		$second->setTextContent('Second part of the text.');
		$second->setUpdatedAt(new \DateTime('2026-11-03T09:30:00+00:00'));
		$this->chunks->method('findBySource')->with('file', 5)->willReturn([$metadata, $first, $second]);

		$this->assertSame(
			[
				'text'        => "First part of the text.\nSecond part of the text.",
				'chunkCount'  => 2,
				'extractedAt' => '2026-11-03T09:30:00+00:00',
			],
			$this->service->readExtractedText(fileId: 5)
		);
	}//end testTheReadCountsContentChunksAndCarriesTheLatestWrite()

	/**
	 * Only a metadata chunk is no text, so the read answers null.
	 *
	 * @return void
	 */
	public function testOnlyAMetadataChunkReadsAsNoText(): void {
		$metadata = new Chunk();
		$metadata->setChunkIndex(-1);
		$metadata->setTextContent('{"title":"x"}');
		$metadata->setPositionReference(['type' => 'metadata']);
		$this->chunks->method('findBySource')->willReturn([$metadata]);

		$this->assertNull($this->service->readExtractedText(fileId: 5));
	}//end testOnlyAMetadataChunkReadsAsNoText()

	/**
	 * A chunk with only a creation time dates the read by it; chunks with no time leave extractedAt null.
	 *
	 * @return void
	 */
	public function testTheCreationTimeStandsInAndNoTimeLeavesTheDateOpen(): void {
		$created = new Chunk();
		$created->setChunkIndex(0);
		$created->setTextContent('Created only.');
		$created->setCreatedAt(new \DateTime('2026-10-01T07:15:00+00:00'));
		$undated = new Chunk();
		$undated->setChunkIndex(0);
		$undated->setTextContent('No time at all.');
		$this->chunks->method('findBySource')->willReturnOnConsecutiveCalls([$created], [$undated]);

		$this->assertSame(expected: '2026-10-01T07:15:00+00:00', actual: $this->service->readExtractedText(fileId: 5)['extractedAt']);
		$this->assertSame(
			expected: ['text' => 'No time at all.', 'chunkCount' => 1, 'extractedAt' => null],
			actual: $this->service->readExtractedText(fileId: 6)
		);
	}//end testTheCreationTimeStandsInAndNoTimeLeavesTheDateOpen()
}//end class
