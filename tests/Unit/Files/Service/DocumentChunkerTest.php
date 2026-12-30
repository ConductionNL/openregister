<?php

/**
 * DocumentChunker unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\DocumentChunker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Files\Service\DocumentChunker::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\ChunkingPlan::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\ChunkSizing::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\SplitLevel::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextSplitPass::class)]
final class DocumentChunkerTest extends TestCase {

	public function testEmptyAndWhitespaceTextHaveNoChunks(): void {
		$chunker = new DocumentChunker(logger: new NullLogger());

		$this->assertSame([], $chunker->chunkDocument(text: ''));
		$this->assertSame([], $chunker->chunkDocument(text: " \n\t "));
	}

	public function testShortTextIsOneChunkWithItsOffsets(): void {
		$chunks = (new DocumentChunker(logger: new NullLogger()))->chunkDocument(text: str_repeat('word ', 40));

		$this->assertCount(1, $chunks);
		$this->assertSame(0, $chunks[0]['start_offset']);
		$this->assertStringStartsWith('word word', $chunks[0]['text']);
	}

	public function testLongTextSplitsIntoChunksNoLargerThanTheSize(): void {
		$text   = str_repeat(str_repeat('sentence part ', 20) . ".\n\n", 20);
		$chunks = (new DocumentChunker(logger: new NullLogger()))->chunkDocument(
			text: $text,
			options: ['chunk_size' => 500, 'chunk_overlap' => 50, 'strategy' => DocumentChunker::FIXED_SIZE]
		);

		$this->assertGreaterThan(1, count($chunks));
		foreach ($chunks as $chunk) {
			$this->assertLessThanOrEqual(500, strlen($chunk['text']));
		}
	}

	public function testAFileKeepsAtMostTheMaximumNumberOfChunks(): void {
		$chunks = (new DocumentChunker(logger: new NullLogger()))->chunkDocument(
			text: str_repeat('abcdefghij ', 40000),
			options: ['chunk_size' => 200, 'chunk_overlap' => 0, 'strategy' => DocumentChunker::FIXED_SIZE]
		);

		$this->assertCount(DocumentChunker::MAX_CHUNKS_PER_FILE, $chunks);
	}
}
