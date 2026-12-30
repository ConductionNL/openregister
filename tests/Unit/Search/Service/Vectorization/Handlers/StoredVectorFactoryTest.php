<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A strategy's vector metadata and an embedding result put together as the
 * vector to store: subject, payload, chunk position and extra metadata.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Vectorization\Handlers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVector;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\StoredVectorFactory;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorChunkPosition;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorPayload;
use OCA\OpenRegister\Search\Service\Vectorization\Handlers\VectorSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredVectorFactory::class)]
#[UsesClass(StoredVector::class)]
#[UsesClass(VectorChunkPosition::class)]
#[UsesClass(VectorPayload::class)]
#[UsesClass(VectorSubject::class)]
final class StoredVectorFactoryTest extends TestCase {

	private const EMBEDDING = ['embedding' => [0.25, -0.5, 1.0], 'model' => 'embed-small', 'dimensions' => 3];

	public function testAVectorTakesItsSubjectAndPayloadFromTheMetadataAndTheEmbedding(): void {
		$vector = (new StoredVectorFactory())->make(['entity_type' => 'object', 'entity_id' => 'o-1'], self::EMBEDDING);

		$this->assertSame('object', $vector->entityType);
		$this->assertSame('o-1', $vector->entityId);
		$this->assertSame([0.25, -0.5, 1.0], $vector->embedding);
		$this->assertSame('embed-small', $vector->model);
		$this->assertSame(3, $vector->dimensions);
	}

	public function testAMetadataThatNamesNoChunkIsOneWholeChunkWithoutText(): void {
		$vector = (new StoredVectorFactory())->make(['entity_type' => 'file', 'entity_id' => 'f-9'], self::EMBEDDING);

		$this->assertSame(0, $vector->chunkIndex);
		$this->assertSame(1, $vector->totalChunks);
		$this->assertNull($vector->chunkText);
		$this->assertSame([], $vector->metadata);
	}

	public function testAChunkKeepsItsPositionTextAndExtraMetadata(): void {
		$metadata = [
			'entity_type'         => 'file',
			'entity_id'           => 'f-9',
			'chunk_index'         => 2,
			'total_chunks'        => 5,
			'chunk_text'          => 'the third part',
			'additional_metadata' => ['page' => 4, 'language' => 'nl'],
		];

		$vector = (new StoredVectorFactory())->make($metadata, self::EMBEDDING);

		$this->assertSame(2, $vector->chunkIndex);
		$this->assertSame(5, $vector->totalChunks);
		$this->assertSame('the third part', $vector->chunkText);
		$this->assertSame(['page' => 4, 'language' => 'nl'], $vector->metadata);
	}

	public function testAFirstChunkIndexOfZeroIsKeptAndNotTakenForMissing(): void {
		$vector = (new StoredVectorFactory())->make(
			['entity_type' => 'file', 'entity_id' => 'f-9', 'chunk_index' => 0, 'total_chunks' => 4],
			self::EMBEDDING
		);

		$this->assertSame(0, $vector->chunkIndex);
		$this->assertSame(4, $vector->totalChunks);
	}
}
