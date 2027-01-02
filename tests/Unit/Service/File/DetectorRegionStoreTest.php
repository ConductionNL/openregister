<?php

/**
 * Unit tests for DetectorRegionStore.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Service\File\DetectorRegionStore;
use OCA\OpenRegister\Service\File\ImageRedactionRecords;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use PHPUnit\Framework\TestCase;

final class DetectorRegionStoreTest extends TestCase {

	private function region(): ImageRegion {
		return new ImageRegion(page: 2, box: ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4], entityType: 'FACE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 0.4.1'));
	}

	public function testANewRegionStoresAnEntityAndARelationOnTheFileAndChunk(): void {
		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->method('findOneInOrganisation')->willReturn(null);
		$entities->expects($this->once())->method('insert')->willReturnCallback(
			function (GdprEntity $entity): GdprEntity {
				$this->assertSame('FACE region p2 0.1000,0.2000,0.3000,0.4000', $entity->getValue());
				$this->assertSame('FACE', $entity->getType());
				$this->assertSame('org-1', $entity->getOrganisation());
				$entity->setId(7);
				return $entity;
			}
		);
		$relations = $this->createMock(EntityRelationMapperInterface::class);
		$relations->method('findByEntityId')->willReturn([]);
		$relations->expects($this->once())->method('insert')->willReturnCallback(
			function (EntityRelation $relation): EntityRelation {
				$this->assertSame(7, $relation->getEntityId());
				$this->assertSame(11, $relation->getFileId());
				$this->assertSame(3, $relation->getChunkId());
				$this->assertSame(2, $relation->getPage());
				$this->assertSame('anonymiq 0.4.1', $relation->getDetectionMethod());
				$relation->setId(42);
				return $relation;
			}
		);
		$store = new DetectorRegionStore(records: new ImageRedactionRecords(chunks: $this->createMock(ChunkSourceReaderInterface::class), relations: $relations, entities: $entities), newRelation: static fn (): EntityRelation => new EntityRelation());

		$stored = $store->storeDetectorRegion(region: $this->region(), target: ['fileId' => 11, 'chunkId' => 3, 'sourceOrganisation' => 'org-1']);

		$this->assertSame(42, $stored->relationId);
	}

	public function testARegionAlreadyStoredOnTheFileReusesItsRelation(): void {
		$entity = new GdprEntity();
		$entity->setId(7);
		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->method('findOneInOrganisation')->willReturn($entity);
		$entities->expects($this->never())->method('insert');
		$existing = new EntityRelation();
		$existing->setId(5);
		$existing->setFileId(11);
		$relations = $this->createMock(EntityRelationMapperInterface::class);
		$relations->method('findByEntityId')->with(7)->willReturn([$existing]);
		$relations->expects($this->never())->method('insert');
		$store = new DetectorRegionStore(records: new ImageRedactionRecords(chunks: $this->createMock(ChunkSourceReaderInterface::class), relations: $relations, entities: $entities), newRelation: static fn (): EntityRelation => new EntityRelation());

		$stored = $store->storeDetectorRegion(region: $this->region(), target: ['fileId' => 11, 'chunkId' => 3, 'sourceOrganisation' => null]);

		$this->assertSame(5, $stored->relationId);
	}
}
