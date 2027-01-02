<?php

/**
 * DocumentChunker
 *
 * Splits extracted text into overlapping chunks, recursively or in fixed windows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use Psr\Log\LoggerInterface;

/**
 * Splits extracted text into chunks for TextExtractionService.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class DocumentChunker {

	/**
	 * Default chunk size in characters
	 *
	 * @var int
	 */
	public const DEFAULT_CHUNK_SIZE = 1000;

	/**
	 * Default overlap between chunks in characters
	 *
	 * @var int
	 */
	public const DEFAULT_CHUNK_OVERLAP = 200;

	/**
	 * Maximum number of chunks kept per file
	 *
	 * @var int
	 */
	public const MAX_CHUNKS_PER_FILE = 1000;

	/**
	 * Recursive character splitting strategy
	 *
	 * @var string
	 */
	public const RECURSIVE_CHARACTER = 'RECURSIVE_CHARACTER';

	/**
	 * Fixed size splitting strategy
	 *
	 * @var string
	 */
	public const FIXED_SIZE = 'FIXED_SIZE';

	/**
	 * Minimum chunk size in characters
	 *
	 * @var int
	 */
	private const MIN_CHUNK_SIZE = TextSplitPass::MIN_CHUNK_SIZE;

	/**
	 * The separators recursive chunking tries, in order of preference:
	 * paragraphs, lines, sentences, clauses, words.
	 *
	 * @var string[]
	 */
	private const CHUNK_SEPARATORS = ["\n\n", "\n", '. ', '! ', '? ', '; ', ', ', ' '];

	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger Logs each chunking run.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Chunk a document into smaller pieces for processing
	 *
	 * This method splits text into manageable chunks with optional overlap.
	 * Supports multiple chunking strategies.
	 *
	 * @param string $text The text to chunk
	 * @param array $options Chunking options (chunk_size, chunk_overlap, strategy)
	 *
	 * @return (int|mixed|string)[][] Array of text chunks
	 *
	 * @psalm-return array<int<0, max>, array{text: mixed|string, start_offset: int|mixed, end_offset: int|mixed}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function chunkDocument(string $text, array $options = []): array {
		$settings = $this->settingsOf(options: $options);
		$this->logChunking(textLength: strlen($text), settings: $settings);

		$startTime = microtime(true);

		// Clean the text first, then split it with the chosen strategy and respect the max chunks limit.
		$chunks = $this->splitText(
			text: $this->cleanText(text: $text),
			plan: new ChunkingPlan(
				strategy: $settings['strategy'],
				sizing: new ChunkSizing(size: $settings['chunk_size'], overlap: $settings['chunk_overlap'])
			)
		);
		$chunks = $this->capChunks(chunks: $chunks);

		$this->logChunked(chunks: $chunks, startTime: $startTime);
		return $chunks;
	}//end chunkDocument()

	/**
	 * The chunk size, overlap and strategy the options ask for, each defaulted when absent.
	 *
	 * @param array<string, mixed> $options Chunking options (chunk_size, chunk_overlap, strategy).
	 *
	 * @return array{chunk_size: mixed, chunk_overlap: mixed, strategy: mixed} The settings.
	 */
	private function settingsOf(array $options): array {
		return [
			'chunk_size' => $options['chunk_size'] ?? self::DEFAULT_CHUNK_SIZE,
			'chunk_overlap' => $options['chunk_overlap'] ?? self::DEFAULT_CHUNK_OVERLAP,
			'strategy' => $options['strategy'] ?? self::RECURSIVE_CHARACTER,
		];
	}//end settingsOf()

	/**
	 * Log the start of a chunking run.
	 *
	 * @param int   $textLength The length of the text to chunk.
	 * @param array $settings   chunk_size, chunk_overlap and strategy, as chunkDocument() resolved them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function logChunking(int $textLength, array $settings): void {
		$this->logger->debug(
			message: '[TextExtractionService] Chunking document',
			context: ['file' => __FILE__, 'line' => __LINE__, 'text_length' => $textLength] + $settings
		);
	}//end logChunking()

	/**
	 * Split cleaned text with a chunking strategy; any strategy but FIXED_SIZE splits recursively.
	 *
	 * Empty text has no chunks.
	 *
	 * @param string       $text The cleaned text.
	 * @param ChunkingPlan $plan The chunking strategy and the target chunk sizing.
	 *
	 * @return array The chunks.
	 */
	private function splitText(string $text, ChunkingPlan $plan): array {
		if ($text === '') {
			return [];
		}

		if ($plan->strategy === self::FIXED_SIZE) {
			return $this->chunkFixedSize(text: $text, sizing: $plan->sizing);
		}

		return $this->chunkRecursive(text: $text, sizing: $plan->sizing);
	}//end splitText()

	/**
	 * Keep at most MAX_CHUNKS_PER_FILE chunks, warning when a file has more.
	 *
	 * @param array $chunks The chunks.
	 *
	 * @return array The chunks, truncated to the limit.
	 */
	private function capChunks(array $chunks): array {
		if (count($chunks) <= self::MAX_CHUNKS_PER_FILE) {
			return $chunks;
		}

		$this->logger->warning(
			message: '[TextExtractionService] File exceeds max chunks, truncating',
			context: ['file' => __FILE__, 'line' => __LINE__, 'chunks' => count($chunks), 'max' => self::MAX_CHUNKS_PER_FILE]
		);
		return array_slice($chunks, 0, self::MAX_CHUNKS_PER_FILE);
	}//end capChunks()

	/**
	 * Log how many chunks a document gave and how long chunking took.
	 *
	 * @param array $chunks    The chunks.
	 * @param float $startTime When chunking started (microtime).
	 *
	 * @return void
	 */
	private function logChunked(array $chunks, float $startTime): void {
		$chunkingTime = round((microtime(true) - $startTime) * 1000.0, 2);

		$this->logger->debug(
			message: '[TextExtractionService] Document chunked successfully',
			context: [
				'file' => __FILE__, 'line' => __LINE__, 'chunk_count' => count($chunks), 'chunking_time_ms' => $chunkingTime,
				'avg_chunk_size' => $this->calculateAvgChunkSize(chunks: $chunks),
			]
		);
	}//end logChunked()

	/**
	 * Clean text by removing excessive whitespace and normalizing
	 *
	 * @param string $text Text to clean
	 *
	 * @return string Cleaned text
	 */
	private function cleanText(string $text): string {
		// Remove null bytes.
		$text = str_replace("\0", '', $text);

		// Normalize line endings.
		$text = str_replace(["\r\n", "\r"], "\n", $text);

		// Remove excessive whitespace but preserve paragraph breaks.
		$text = preg_replace('/[ \t]+/', ' ', $text);
		$text = preg_replace('/\n{3,}/', "\n\n", $text);

		return trim($text);
	}//end cleanText()

	/**
	 * Chunk text using fixed size with overlap
	 *
	 * @param string      $text   Text to chunk
	 * @param ChunkSizing $sizing Target chunk size and overlap size
	 *
	 * @return (int|string)[][] Array of chunk objects with text, start_offset, end_offset
	 *
	 * @psalm-return array<int<0, max>, array{text: string, start_offset: int<0, max>, end_offset: int<0, max>}>
	 */
	private function chunkFixedSize(string $text, ChunkSizing $sizing): array {
		if (strlen($text) <= $sizing->size) {
			return $this->wholeTextChunk(text: $text);
		}

		return $this->fixedWindows(text: $text, sizing: $sizing);
	}//end chunkFixedSize()

	/**
	 * The overlapping fixed-size windows of a text longer than one chunk.
	 *
	 * @param string      $text   Text to chunk, longer than the chunk size.
	 * @param ChunkSizing $sizing Target chunk size and overlap size
	 *
	 * @return array<int, array{text: string, start_offset: int, end_offset: int}>
	 */
	private function fixedWindows(string $text, ChunkSizing $sizing): array {
		$chunks = [];
		$offset = 0;
		while ($offset < strlen($text)) {
			$chunk = $this->fixedWindow(text: substr($text, $offset, ($sizing->size + 1)), chunkSize: $sizing->size);
			array_push($chunks, ...$this->keptWindow(chunk: $chunk, offset: $offset));

			// If chunk cannot advance past overlap (e.g. final sliver of text),
			// stop: the remainder is already captured above or too small to emit.
			// Prevents an infinite loop on a tail no longer than the overlap.
			$advance = (strlen($chunk) - $sizing->overlap);
			if ($advance < 1) {
				break;
			}

			$offset += $advance;
		}//end while

		return $chunks;
	}//end fixedWindows()

	/**
	 * A window as a trimmed chunk, or nothing when it is too small to emit.
	 *
	 * @param string $chunk  The window's text.
	 * @param int    $offset Where the window starts in the text.
	 *
	 * @return array<int, array{text: string, start_offset: int, end_offset: int}> Zero or one chunk.
	 */
	private function keptWindow(string $chunk, int $offset): array {
		if (strlen(trim($chunk)) < self::MIN_CHUNK_SIZE) {
			return [];
		}

		return [$this->trimmedChunk(chunk: $chunk, offset: $offset)];
	}//end keptWindow()

	/**
	 * The one chunk of a text that fits a chunk.
	 *
	 * @param string $text The text.
	 *
	 * @return list<array{text: string, start_offset: int, end_offset: int}> The chunk.
	 */
	private function wholeTextChunk(string $text): array {
		return [['text' => $text, 'start_offset' => 0, 'end_offset' => strlen($text)]];
	}//end wholeTextChunk()

	/**
	 * The next fixed-size window, broken at a word boundary when one sits near its end.
	 *
	 * @param string $text      The text from the window's start, one character past the window when more follows.
	 * @param int    $chunkSize Target chunk size.
	 *
	 * @return string The window.
	 */
	private function fixedWindow(string $text, int $chunkSize): string {
		if (strlen($text) <= $chunkSize) {
			return $text;
		}

		$chunk = substr($text, 0, $chunkSize);
		$lastSpace = strrpos($chunk, ' ');
		if ($lastSpace !== false && (float)$lastSpace > (float)$chunkSize * 0.8) {
			return substr($chunk, 0, $lastSpace);
		}

		return $chunk;
	}//end fixedWindow()

	/**
	 * A chunk with its offsets aligned to the trimmed text that is stored.
	 *
	 * Trimming drops leading whitespace, so the first character of `text_content`
	 * sits that many bytes after the window start. Persisting the raw offset would
	 * make every regex offset computed against `text_content` (and added to
	 * start_offset by ChunkTextMatcher) wrong by that amount, and two overlapping
	 * chunks would derive DIFFERENT absolute positions for the same occurrence,
	 * defeating absolute-position dedup (design D2).
	 *
	 * @param string $chunk  The window.
	 * @param int    $offset Its absolute start.
	 *
	 * @return array{text: string, start_offset: int, end_offset: int} The chunk.
	 */
	private function trimmedChunk(string $chunk, int $offset): array {
		$trimmed = trim($chunk);
		$start = ($offset + strlen($chunk) - strlen(ltrim($chunk)));

		return ['text' => $trimmed, 'start_offset' => $start, 'end_offset' => ($start + strlen($trimmed))];
	}//end trimmedChunk()

	/**
	 * Chunk text recursively by trying different separators
	 *
	 * This method tries to split by:
	 * 1. Double newlines (paragraphs)
	 * 2. Single newlines (lines)
	 * 3. Sentence endings (. ! ?)
	 * 4. Clauses (; ,)
	 * 5. Words (spaces)
	 *
	 * @param string      $text   Text to chunk
	 * @param ChunkSizing $sizing Target chunk size and overlap size
	 *
	 * @return (int|mixed|string)[][] Array of chunk objects with text, start_offset, end_offset
	 *
	 * @psalm-return array<int<0, max>, array{text: mixed|string, start_offset: int|mixed, end_offset: int|mixed}>
	 */
	private function chunkRecursive(string $text, ChunkSizing $sizing): array {
		// If text is already small enough, return it.
		if (strlen($text) <= $sizing->size) {
			return $this->wholeTextChunk(text: $text);
		}

		return $this->recursiveSplit(text: $text, level: new SplitLevel(separators: self::CHUNK_SEPARATORS, sizing: $sizing));
	}//end chunkRecursive()

	/**
	 * Recursively split text using different separators
	 *
	 * @param string     $text  Text to split
	 * @param SplitLevel $level The separators still to try and the target chunk sizing
	 *
	 * @return (int|mixed|string)[][] Array of chunk objects with text, start_offset, end_offset
	 *
	 * @psalm-return array<int<0, max>, array{text: mixed|string, start_offset: int|mixed, end_offset: int|mixed}>
	 *
	 */
	private function recursiveSplit(string $text, SplitLevel $level): array {
		if (strlen($text) <= $level->sizing->size) {
			return $this->wholeTextChunk(text: $text);
		}

		if ($level->separators === []) {
			return $this->chunkFixedSize(text: $text, sizing: $level->sizing);
		}

		return $this->splitOnFirstSeparator(text: $text, level: $level);
	}//end recursiveSplit()

	/**
	 * Split text on the first separator still to try; a piece larger than a chunk goes one level deeper.
	 *
	 * @param string     $text  Text to split, longer than a chunk.
	 * @param SplitLevel $level The separators still to try (at least one) and the target chunk sizing.
	 *
	 * @return array<int, array<string, mixed>> The chunks with text, start_offset and end_offset.
	 */
	private function splitOnFirstSeparator(string $text, SplitLevel $level): array {
		$separator = $level->separators[0];
		$pass = new TextSplitPass(separator: $separator, chunkSize: $level->sizing->size, chunkOverlap: $level->sizing->overlap);
		foreach (explode($separator, $text) as $piece) {
			if ($this->placePiece(pass: $pass, piece: $piece) === false) {
				// A single piece larger than a chunk is split on the next separator.
				$pass->addSplitPiece(piece: $piece, subChunks: $this->recursiveSplit(text: $piece, level: $level->deeper()));
			}
		}

		return $pass->chunks();
	}//end splitOnFirstSeparator()

	/**
	 * Place one piece in a split pass: appended, or closing the current chunk.
	 *
	 * @param TextSplitPass $pass  The pass over one separator.
	 * @param string        $piece The piece.
	 *
	 * @return bool False when the piece is larger than a chunk and must be split on the next separator.
	 */
	private function placePiece(TextSplitPass $pass, string $piece): bool {
		if ($pass->append(piece: $piece) === true) {
			return true;
		}

		if ($pass->hasCurrent() === true) {
			$pass->closeWith(piece: $piece);
			return true;
		}

		return false;
	}//end placePiece()

	/**
	 * Calculate average chunk size from chunks array
	 *
	 * @param array $chunks Array of chunk arrays with 'text' key
	 *
	 * @return float Average chunk size in characters
	 *
	 */
	private function calculateAvgChunkSize(array $chunks): float {
		if ($chunks === []) {
			return 0.0;
		}

		$totalSize = 0;
		foreach ($chunks as $chunk) {
			$totalSize += strlen($this->chunkText(chunk: $chunk));
		}

		return round($totalSize / count($chunks), 2);
	}//end calculateAvgChunkSize()

	/**
	 * The text of a chunk, which is a row with a `text` key or a plain string.
	 *
	 * @param mixed $chunk The chunk.
	 *
	 * @return string The text; empty for anything else.
	 */
	private function chunkText(mixed $chunk): string {
		if (is_string($chunk) === true) {
			return $chunk;
		}

		if (is_array($chunk) === true) {
			return ($chunk['text'] ?? '');
		}

		return '';
	}//end chunkText()
}//end class
