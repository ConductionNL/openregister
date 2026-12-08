<?php

/**
 * ChunkVectorIndex delegates each vector-index write to the service callers use today.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization;

use OCA\OpenRegister\Search\Service\Vectorization\ChunkVectorIndex;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorFactory;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorFactoryInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\ChunkVectorSourceInterface;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorStorageHandlerInterface;
use OCA\OpenRegister\Search\Service\VectorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Batch, chunk and backfill reach the same services with the same arguments, and their failures pass through.
 */
final class ChunkVectorIndexTest extends TestCase {

	/**
	 * A chunk as a vector source.
	 *
	 * @return ChunkVectorSourceInterface
	 */
	private function chunk(): ChunkVectorSourceInterface {
		$chunk = $this->createMock(ChunkVectorSourceInterface::class);
		$chunk->method('sourceType')->willReturn('file');
		$chunk->method('sourceId')->willReturn(42);
		$chunk->method('chunkIndex')->willReturn(1);
		$chunk->method('text')->willReturn('some text');
		$chunk->method('startOffset')->willReturn(0);
		$chunk->method('endOffset')->willReturn(9);
		$chunk->method('totalChunks')->willReturn(3);

		return $chunk;
	}//end chunk()

	/**
	 * A batch is the vectorization service's batch, unchanged.
	 *
	 * @return void
	 */
	public function testVectorizeBatchDelegatesToTheVectorizationService(): void {
		$vectorization = $this->createMock(VectorizationServiceInterface::class);
		$vectorization->expects($this->once())->method('vectorizeBatch')
			->with('file', ['mode' => 'serial', 'max_files' => 5])
			->willReturn(['success' => true, 'processed' => 5]);

		$index = new ChunkVectorIndex(
			vectorization: $vectorization,
			vectors: $this->createMock(ChunkVectorFactoryInterface::class),
			storage: $this->createMock(VectorStorageHandlerInterface::class)
		);

		$this->assertSame(['success' => true, 'processed' => 5], $index->vectorizeBatch(entityType: 'file', options: ['mode' => 'serial', 'max_files' => 5]));
	}//end testVectorizeBatchDelegatesToTheVectorizationService()

	/**
	 * A chunk is built by the factory and stored by the storage handler; the stored id comes back.
	 *
	 * @return void
	 */
	public function testStoreChunkBuildsTheVectorAndStoresIt(): void {
		$chunk     = $this->chunk();
		$embedding = ['embedding' => [0.1, 0.2], 'model' => 'm', 'dimensions' => 2];
		$expected  = (new ChunkVectorFactory())->forChunk(source: $chunk, embeddingData: $embedding);

		$storage = $this->createMock(VectorStorageHandlerInterface::class);
		$storage->expects($this->once())->method('storeVector')
			->with($this->callback(fn (StoredVector $vector): bool => $vector == $expected))
			->willReturn(99);

		$index = new ChunkVectorIndex(
			vectorization: $this->createMock(VectorizationServiceInterface::class),
			vectors: new ChunkVectorFactory(),
			storage: $storage
		);

		$this->assertSame(99, $index->storeChunk(chunk: $chunk, embedding: $embedding));
	}//end testStoreChunkBuildsTheVectorAndStoresIt()

	/**
	 * A storage failure is not swallowed.
	 *
	 * @return void
	 */
	public function testStoreChunkPassesAStorageFailureOn(): void {
		$storage = $this->createMock(VectorStorageHandlerInterface::class);
		$storage->method('storeVector')->willThrowException(new RuntimeException('down'));

		$index = new ChunkVectorIndex(
			vectorization: $this->createMock(VectorizationServiceInterface::class),
			vectors: new ChunkVectorFactory(),
			storage: $storage
		);

		$this->expectException(RuntimeException::class);
		$index->storeChunk(chunk: $this->chunk(), embedding: ['embedding' => [0.1], 'model' => 'm', 'dimensions' => 1]);
	}//end testStoreChunkPassesAStorageFailureOn()

	/**
	 * The backfill is the storage handler's backfill, with batch size and cursor.
	 *
	 * @return void
	 */
	public function testBackfillDelegatesToTheStorageHandler(): void {
		$result  = ['converted' => 4, 'failed' => 0, 'last_id' => 120, 'remaining' => 10];
		$storage = $this->createMock(VectorStorageHandlerInterface::class);
		$storage->expects($this->once())->method('backfillEmbeddingVectors')->with(50, 100)->willReturn($result);

		$index = new ChunkVectorIndex(
			vectorization: $this->createMock(VectorizationServiceInterface::class),
			vectors: $this->createMock(ChunkVectorFactoryInterface::class),
			storage: $storage
		);

		$this->assertSame($result, $index->backfill(batchSize: 50, afterId: 100));
	}//end testBackfillDelegatesToTheStorageHandler()
}//end class
