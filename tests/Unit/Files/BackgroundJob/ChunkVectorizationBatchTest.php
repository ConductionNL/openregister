<?php

/**
 * ChunkVectorizationBatch::vectorize called directly, without the job around it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\Search\VectorIndexInterface;
use OCA\OpenRegister\Search\Service\Vectorization\ChunkVectorIndex;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use Exception;
use OCA\OpenRegister\Files\BackgroundJob\ChunkVectorizationBatch;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\EmbeddingGeneratorInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorFactory;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorStorageHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One batch: the unvectorized chunks are embedded in one call, each stored and marked, failures left for the next run.
 *
 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md#5.2
 */
class ChunkVectorizationBatchTest extends TestCase {
	/** @var list<StoredVector> */
	private array $stored = [];

	/** @var list<Chunk> */
	private array $updated = [];

	/** @var list<array{0: string, 1: int}> */
	private array $sourceReads = [];

	/** @var list<array{0: string, 1: array<string, mixed>}> */
	private array $warnings = [];

	/** @var list<list<string>> */
	private array $embedCalls = [];

	private function chunk(int $id, string $type, int $sourceId, ?string $text, int $index = 0): Chunk {
		$chunk = new Chunk();
		$chunk->setId($id);
		$chunk->setSourceType($type);
		$chunk->setSourceId($sourceId);
		if ($text !== null) {
			$chunk->setTextContent($text);
		}

		$chunk->setChunkIndex($index);
		$chunk->setVectorized(false);
		return $chunk;
	}

	private static function ok(float $value): array {
		return ['embedding' => [$value, $value + 0.5], 'model' => 'm1', 'dimensions' => 2];
	}

	/**
	 * @param list<Chunk>                $chunks
	 * @param array<string, int>         $sourceSizes chunk count per `<type>_<id>`
	 * @param array<int, mixed>|Exception $results    batch-embedding answer, or the provider's failure
	 * @param list<string>               $storeFails  chunk texts whose vector cannot be stored
	 */
	private function batch(array $chunks, array $sourceSizes = [], array|Exception $results = [], array $storeFails = [], ?int $limit = null): ChunkVectorizationBatch {
		$store = $this->createMock(ChunkStoreInterface::class);
		$find = $store->expects($this->once())->method('findUnvectorized')->willReturn($chunks);
		if ($limit !== null) {
			$find->with($limit);
		}

		$store->method('findBySource')->willReturnCallback(function (string $type, int $id) use ($sourceSizes): array {
			$this->sourceReads[] = [$type, $id];
			return array_fill(0, $sourceSizes[$type.'_'.$id] ?? 0, new Chunk());
		});
		$store->method('update')->willReturnCallback(function (Chunk $chunk): Chunk {
			$this->updated[] = $chunk;
			return $chunk;
		});

		$embeddings = $this->createMock(EmbeddingGeneratorInterface::class);
		$embeddings->method('generateBatchEmbeddings')->willReturnCallback(function (array $texts) use ($results): array {
			$this->embedCalls[] = $texts;
			if ($results instanceof Exception) {
				throw $results;
			}

			return $results;
		});

		$storage = $this->createMock(VectorStorageHandlerInterface::class);
		$storage->method('storeVector')->willReturnCallback(function (StoredVector $vector) use ($storeFails): int {
			if (in_array((string)$vector->chunkText, $storeFails, true) === true) {
				throw new RuntimeException('disk full');
			}

			$this->stored[] = $vector;
			return count($this->stored);
		});

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string|\Stringable $message, array $context = []): void {
			$this->warnings[] = [(string)$message, $context];
		});

		$services = [
			ChunkStoreInterface::class           => $store,
			EmbeddingGeneratorInterface::class   => $embeddings,
			VectorIndexInterface::class          => new ChunkVectorIndex(
				vectorization: $this->createMock(originalClassName: VectorizationServiceInterface::class),
				vectors: new ChunkVectorFactory(),
				storage: $storage
			),
			LoggerInterface::class               => $logger,
		];
		$container = new class($services) implements ContainerInterface {
			public function __construct(private readonly array $services) {
			}

			public function get(string $id): mixed {
				return $this->services[$id];
			}

			public function has(string $id): bool {
				return isset($this->services[$id]);
			}
		};

		return new ChunkVectorizationBatch($container);
	}

	public function testAnEmptyBatchEmbedsNothingAndAsksForFifty(): void {
		$this->assertSame([0, 0], $this->batch([], limit: 50)->vectorize());
		$this->assertSame([], $this->embedCalls);
		$this->assertSame([], $this->updated);
	}

	public function testEveryChunkIsEmbeddedInOneCallStoredAndMarkedVectorized(): void {
		$chunks = [
			$this->chunk(1, 'file', 42, 'alpha', 0),
			$this->chunk(2, 'file', 42, 'beta', 1),
			$this->chunk(3, 'object', 7, 'gamma', 0),
		];

		$result = $this->batch($chunks, ['file_42' => 3, 'object_7' => 1], [self::ok(0.1), self::ok(0.2), self::ok(0.3)])->vectorize();

		$this->assertSame([3, 0], $result);
		$this->assertSame([['alpha', 'beta', 'gamma']], $this->embedCalls);
		$this->assertSame($chunks, $this->updated);
		foreach ($chunks as $chunk) {
			$this->assertTrue($chunk->getVectorized());
			$this->assertNotNull($chunk->getUpdatedAt());
		}

		$this->assertSame(['file', 'file', 'object'], array_map(static fn (StoredVector $v): string => $v->entityType, $this->stored));
		$this->assertSame(['42', '42', '7'], array_map(static fn (StoredVector $v): string => $v->entityId, $this->stored));
		$this->assertSame([3, 3, 1], array_map(static fn (StoredVector $v): int => $v->totalChunks, $this->stored));
		$this->assertSame([0, 1, 0], array_map(static fn (StoredVector $v): int => $v->chunkIndex, $this->stored));
		$this->assertSame([0.2, 0.7], $this->stored[1]->embedding);
		$this->assertSame([], $this->warnings);
	}

	public function testTheSourceSizeIsReadOncePerSourcePerBatch(): void {
		$chunks = [
			$this->chunk(1, 'file', 42, 'a', 0),
			$this->chunk(2, 'file', 42, 'b', 1),
			$this->chunk(3, 'file', 43, 'c', 0),
			$this->chunk(4, 'file', 42, 'd', 2),
		];

		$this->batch($chunks, ['file_42' => 3, 'file_43' => 1], [self::ok(0.1), self::ok(0.2), self::ok(0.3), self::ok(0.4)])->vectorize();

		$this->assertSame([['file', 42], ['file', 43]], $this->sourceReads);
	}

	public function testAChunkWithoutTextIsEmbeddedAsAnEmptyString(): void {
		$this->batch([$this->chunk(1, 'file', 42, null)], ['file_42' => 1], [self::ok(0.1)])->vectorize();

		$this->assertSame([['']], $this->embedCalls);
	}

	public function testAChunkWithoutAnEmbeddingIsLoggedLeftUnmarkedAndCountedFailed(): void {
		$chunks = [
			$this->chunk(1, 'file', 42, 'a', 0),
			$this->chunk(2, 'file', 42, 'b', 1),
			$this->chunk(3, 'file', 42, 'c', 2),
			$this->chunk(4, 'file', 42, 'd', 3),
		];

		$result = $this->batch($chunks, ['file_42' => 4], [null, ['embedding' => null, 'error' => 'timeout'], self::ok(0.5)])->vectorize();

		$this->assertSame([1, 3], $result);
		$this->assertSame([$chunks[2]], $this->updated);
		$this->assertFalse($chunks[0]->getVectorized());
		$this->assertFalse($chunks[1]->getVectorized());
		$this->assertFalse($chunks[3]->getVectorized());
		$this->assertCount(3, $this->warnings);
		$this->assertStringContainsString('Embedding failed for chunk', $this->warnings[0][0]);
		$this->assertSame([1, 'No embedding returned'], [$this->warnings[0][1]['chunk_id'], $this->warnings[0][1]['error']]);
		$this->assertSame([2, 'timeout'], [$this->warnings[1][1]['chunk_id'], $this->warnings[1][1]['error']]);
		$this->assertSame([4, 'No embedding returned'], [$this->warnings[2][1]['chunk_id'], $this->warnings[2][1]['error']]);
	}

	public function testAVectorThatCannotBeStoredIsLoggedAndTheRestOfTheBatchGoesOn(): void {
		$chunks = [
			$this->chunk(1, 'file', 42, 'a', 0),
			$this->chunk(2, 'file', 42, 'b', 1),
		];

		$result = $this->batch($chunks, ['file_42' => 2], [self::ok(0.1), self::ok(0.2)], ['a'])->vectorize();

		$this->assertSame([1, 1], $result);
		$this->assertSame([$chunks[1]], $this->updated);
		$this->assertFalse($chunks[0]->getVectorized());
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('Failed to store vector for chunk', $this->warnings[0][0]);
		$this->assertSame([1, 'disk full'], [$this->warnings[0][1]['chunk_id'], $this->warnings[0][1]['error']]);
	}

	public function testAnUnavailableProviderFailsTheWholeBatch(): void {
		$chunk = $this->chunk(1, 'file', 42, 'a');

		try {
			$this->batch([$chunk], ['file_42' => 1], new Exception('no provider configured'))->vectorize();
			$this->fail('The provider failure should reach the job.');
		} catch (Exception $e) {
			$this->assertSame('no provider configured', $e->getMessage());
		}

		$this->assertSame([], $this->updated);
		$this->assertFalse($chunk->getVectorized());
	}
}
