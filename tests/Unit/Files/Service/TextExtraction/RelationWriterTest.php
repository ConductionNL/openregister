<?php

/**
 * RelationWriterTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCA\OpenRegister\Files\Service\TextExtraction\RelationSource;
use OCA\OpenRegister\Files\Service\TextExtraction\RelationWriter;
use PHPUnit\Framework\MockObject\MockObject;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Tests how a detected entity becomes a stored relation.
 */
class RelationWriterTest extends TestCase {

	/**
	 * The relation mapper the writer stores through.
	 *
	 * @var EntityRelationMapperInterface&MockObject
	 */
	private EntityRelationMapperInterface $mapper;

	/**
	 * Build the writer over a mocked relation mapper.
	 *
	 * @return RelationWriter
	 */
	private function writer(): RelationWriter {
		$this->mapper = $this->createMock(EntityRelationMapperInterface::class);
		$stores       = new EntityRecognitionStores(
			chunkMapper: $this->createMock(ChunkSourceReaderInterface::class),
			entityMapper: $this->createMock(GdprEntityMapperInterface::class),
			entityRelationMapper: $this->mapper,
			db: $this->createMock(IDBConnection::class)
		);

		return new RelationWriter(stores: $stores, source: new RelationSource(container: null));
	}//end writer()

	/**
	 * Build a file chunk.
	 *
	 * @return Chunk
	 */
	private function chunk(): Chunk {
		$chunk = new Chunk();
		$chunk->setSourceType('file');
		$chunk->setSourceId(12);

		return $chunk;
	}//end chunk()

	/**
	 * A relation carries the entity, the position and the confidence of the detection.
	 *
	 * @return void
	 */
	public function testBuildCopiesTheDetection(): void {
		$entity = new GdprEntity();
		$entity->setId(5);

		$relation = $this->writer()->build(
			entity: $entity,
			detected: ['position_start' => 3, 'position_end' => 9, 'confidence' => 0.8]
		);

		$this->assertSame(5, $relation->getEntityId());
		$this->assertSame(3, $relation->getPositionStart());
		$this->assertSame(9, $relation->getPositionEnd());
		$this->assertSame(0.8, $relation->getConfidence());
	}//end testBuildCopiesTheDetection()

	/**
	 * The method is the detection's own when it names one, else the scan's.
	 *
	 * @return void
	 */
	public function testMethodOfPrefersTheDetectionsOwn(): void {
		$this->assertSame('presidio', $this->writer()->methodOf(detected: ['detectionMethod' => 'presidio'], method: 'regex'));
		$this->assertSame('regex', $this->writer()->methodOf(detected: ['detectionMethod' => ''], method: 'regex'));
		$this->assertSame('regex', $this->writer()->methodOf(detected: [], method: 'regex'));
	}//end testMethodOfPrefersTheDetectionsOwn()

	/**
	 * The summary of a stored entity names its type, value and confidence only.
	 *
	 * @return void
	 */
	public function testSummaryNamesTypeValueAndConfidence(): void {
		$this->assertSame(
			['type' => 'EMAIL', 'value' => 'a@b.nl', 'confidence' => 0.9],
			$this->writer()->summaryOf(detected: ['type' => 'EMAIL', 'value' => 'a@b.nl', 'confidence' => 0.9, 'position_start' => 1])
		);
	}//end testSummaryNamesTypeValueAndConfidence()

	/**
	 * A relation not stored yet at its position is inserted, with its source set.
	 *
	 * @return void
	 */
	public function testStoreInsertsANewRelationWithItsSource(): void {
		$writer = $this->writer();
		$this->mapper->method('existsForFileAtPosition')->willReturn(false);
		$relation = new EntityRelation();
		$this->mapper->expects($this->once())->method('insert')->with($relation);

		$writer->store(relation: $relation, chunk: $this->chunk());

		$this->assertSame(12, $relation->getFileId());
	}//end testStoreInsertsANewRelationWithItsSource()

	/**
	 * A relation already stored at its position is not inserted twice.
	 *
	 * @return void
	 */
	public function testStoreSkipsARelationAlreadyAtThatPosition(): void {
		$writer = $this->writer();
		$this->mapper->method('existsForFileAtPosition')->willReturn(true);
		$this->mapper->expects($this->never())->method('insert');

		$writer->store(relation: new EntityRelation(), chunk: $this->chunk());
	}//end testStoreSkipsARelationAlreadyAtThatPosition()

}//end class
