<?php

/**
 * RelationSourceTest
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Service\TextExtraction\RelationSource;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderFindInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests where a relation says its chunk came from.
 */
class RelationSourceTest extends TestCase {

	/**
	 * Build a chunk of a source type.
	 *
	 * @param string $type The source type.
	 * @param int    $id   The source id.
	 *
	 * @return Chunk
	 */
	private function chunk(string $type, int $id): Chunk {
		$chunk = new Chunk();
		$chunk->setSourceType($type);
		$chunk->setSourceId($id);

		return $chunk;
	}//end chunk()

	/**
	 * A file chunk sets the file id and no object columns.
	 *
	 * @return void
	 */
	public function testAFileChunkSetsTheFileId(): void {
		$relation = new EntityRelation();

		(new RelationSource(container: null))->mark(relation: $relation, chunk: $this->chunk('file', 41));

		$this->assertSame(41, $relation->getFileId());
		$this->assertNull($relation->getObjectId());
	}//end testAFileChunkSetsTheFileId()

	/**
	 * An object chunk without a container sets only the object id.
	 *
	 * @return void
	 */
	public function testAnObjectChunkWithoutAContainerSetsTheObjectId(): void {
		$relation = new EntityRelation();

		(new RelationSource(container: null))->mark(relation: $relation, chunk: $this->chunk('object', 7));

		$this->assertSame(7, $relation->getObjectId());
		$this->assertNull($relation->getObjectUuid());
	}//end testAnObjectChunkWithoutAContainerSetsTheObjectId()

	/**
	 * An object chunk takes the register, schema and uuid of the object it resolves to.
	 *
	 * @return void
	 */
	public function testAnObjectChunkTakesTheObjectsRegisterSchemaAndUuid(): void {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('9');
		$object->setUuid('abc-123');
		$mapper = $this->createMock(ObjectReaderFindInterface::class);
		$mapper->method('find')->willReturn($object);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectReaderFindInterface::class)->willReturn($mapper);
		$relation = new EntityRelation();

		(new RelationSource(container: $container))->mark(relation: $relation, chunk: $this->chunk('object', 7));

		$this->assertSame('3', $relation->getRegisterId());
		$this->assertSame('9', $relation->getSchemaId());
		$this->assertSame('abc-123', $relation->getObjectUuid());
	}//end testAnObjectChunkTakesTheObjectsRegisterSchemaAndUuid()

	/**
	 * A failing object lookup leaves the extra columns empty.
	 *
	 * @return void
	 */
	public function testAFailingObjectLookupLeavesTheColumnsEmpty(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no mapper'));
		$relation = new EntityRelation();

		(new RelationSource(container: $container))->mark(relation: $relation, chunk: $this->chunk('object', 7));

		$this->assertSame(7, $relation->getObjectId());
		$this->assertNull($relation->getRegisterId());
	}//end testAFailingObjectLookupLeavesTheColumnsEmpty()

}//end class
