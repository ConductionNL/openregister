<?php

/**
 * StoredVectorFactory turns a stored row's metadata and embedding data into a StoredVector.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVectorFactory;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorChunkPosition;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorPayload;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The factory copies every field and fills the chunk position and metadata defaults.
 */
#[CoversClass(StoredVectorFactory::class)]
#[UsesClass(StoredVector::class)]
#[UsesClass(VectorSubject::class)]
#[UsesClass(VectorPayload::class)]
#[UsesClass(VectorChunkPosition::class)]
final class StoredVectorFactoryTest extends TestCase
{
    /**
     * The embedding data of one vector.
     *
     * @return array<string, mixed>
     */
    private function embeddingData(): array
    {
        return ['embedding' => [0.25, -0.5, 1.0], 'model' => 'text-embedding-3-small', 'dimensions' => 3];
    }//end embeddingData()

    /**
     * Every given field lands on the stored vector.
     *
     * @return void
     */
    public function testEveryGivenFieldIsCopied(): void
    {
        $vector = (new StoredVectorFactory())->make(
            metadata: [
                'entity_type'         => 'object',
                'entity_id'           => 'b6a1c2d3-0000-4000-8000-000000000001',
                'chunk_index'         => 2,
                'total_chunks'        => 5,
                'chunk_text'          => 'third chunk',
                'additional_metadata' => ['register' => 7, 'schema' => 9],
            ],
            embeddingData: $this->embeddingData()
        );

        $this->assertSame('object', $vector->entityType);
        $this->assertSame('b6a1c2d3-0000-4000-8000-000000000001', $vector->entityId);
        $this->assertSame([0.25, -0.5, 1.0], $vector->embedding);
        $this->assertSame('text-embedding-3-small', $vector->model);
        $this->assertSame(3, $vector->dimensions);
        $this->assertSame(2, $vector->chunkIndex);
        $this->assertSame(5, $vector->totalChunks);
        $this->assertSame('third chunk', $vector->chunkText);
        $this->assertSame(['register' => 7, 'schema' => 9], $vector->metadata);
    }//end testEveryGivenFieldIsCopied()

    /**
     * Without chunk fields the vector is the only chunk of one, without text and without metadata.
     *
     * @return void
     */
    public function testMissingChunkFieldsDefaultToASingleChunk(): void
    {
        $vector = (new StoredVectorFactory())->make(
            metadata: ['entity_type' => 'file', 'entity_id' => '42'],
            embeddingData: $this->embeddingData()
        );

        $this->assertSame('file', $vector->entityType);
        $this->assertSame('42', $vector->entityId);
        $this->assertSame(0, $vector->chunkIndex);
        $this->assertSame(1, $vector->totalChunks);
        $this->assertNull($vector->chunkText);
        $this->assertSame([], $vector->metadata);
    }//end testMissingChunkFieldsDefaultToASingleChunk()

    /**
     * Fields that are present but null fall back to the same defaults.
     *
     * @return void
     */
    public function testNullChunkFieldsFallBackToTheDefaults(): void
    {
        $vector = (new StoredVectorFactory())->make(
            metadata: [
                'entity_type'         => 'object',
                'entity_id'           => 'x',
                'chunk_index'         => null,
                'total_chunks'        => null,
                'chunk_text'          => null,
                'additional_metadata' => null,
            ],
            embeddingData: $this->embeddingData()
        );

        $this->assertSame(0, $vector->chunkIndex);
        $this->assertSame(1, $vector->totalChunks);
        $this->assertNull($vector->chunkText);
        $this->assertSame([], $vector->metadata);
    }//end testNullChunkFieldsFallBackToTheDefaults()
}//end class
