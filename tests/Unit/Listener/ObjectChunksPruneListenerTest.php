<?php

/**
 * A permanent object delete removes the object's content-search chunks by uuid.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-delete-drops-chunks/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Listener\ObjectChunksPruneListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Checks which uuids the listener asks the chunk store to delete.
 */
class ObjectChunksPruneListenerTest extends TestCase {

	/**
	 * An object with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	/**
	 * A permanent delete removes the chunks of that uuid and no other.
	 *
	 * @spec openspec/changes/object-delete-drops-chunks/specs/text-extraction/spec.md#scenario-a-deleted-objects-chunks-go-with-it
	 *
	 * @return void
	 */
	public function testAPermanentDeleteRemovesTheChunksOfThatUuid(): void {
		$chunks = $this->createMock(originalClassName: ChunkMapperInterface::class);
		$chunks->expects($this->once())->method('deleteByObjectUuid')->with('uuid-a');
		$listener = new ObjectChunksPruneListener(chunks: $chunks, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$listener->handle(new ObjectDeletedEvent(object: $this->object(uuid: 'uuid-a')));
	}//end testAPermanentDeleteRemovesTheChunksOfThatUuid()

	/**
	 * Two objects that share a numeric id are told apart by uuid: only the deleted one's chunks go.
	 *
	 * @spec openspec/changes/object-delete-drops-chunks/specs/text-extraction/spec.md#scenario-another-object-under-the-same-numeric-id-keeps-its-chunks
	 *
	 * @return void
	 */
	public function testAnotherObjectWithTheSameNumericIdKeepsItsChunks(): void {
		$a = $this->object(uuid: 'uuid-a');
		$a->setId(7);
		$b = $this->object(uuid: 'uuid-b');
		$b->setId(7);

		$deleted = [];
		$chunks = $this->createMock(originalClassName: ChunkMapperInterface::class);
		$chunks->method('deleteByObjectUuid')->willReturnCallback(function (string $uuid) use (&$deleted): void {
			$deleted[] = $uuid;
		});
		$listener = new ObjectChunksPruneListener(chunks: $chunks, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$listener->handle(new ObjectDeletedEvent(object: $a));

		$this->assertSame(expected: ['uuid-a'], actual: $deleted);
		$this->assertNotContains(needle: $b->getUuid(), haystack: $deleted);
	}//end testAnotherObjectWithTheSameNumericIdKeepsItsChunks()

	/**
	 * A soft delete keeps the chunks, so a restored object is still searchable.
	 *
	 * @return void
	 */
	public function testASoftDeleteKeepsTheChunks(): void {
		$chunks = $this->createMock(originalClassName: ChunkMapperInterface::class);
		$chunks->expects($this->never())->method('deleteByObjectUuid');
		$listener = new ObjectChunksPruneListener(chunks: $chunks, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$listener->handle((new ObjectDeletedEvent(object: $this->object(uuid: 'uuid-a')))->asSoft());
	}//end testASoftDeleteKeepsTheChunks()

	/**
	 * A failing chunk store never reaches the deletion.
	 *
	 * @return void
	 */
	public function testAFailingChunkStoreDoesNotBlockTheDeletion(): void {
		$chunks = $this->createMock(originalClassName: ChunkMapperInterface::class);
		$chunks->method('deleteByObjectUuid')->willThrowException(new \RuntimeException('db down'));
		$listener = new ObjectChunksPruneListener(chunks: $chunks, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$listener->handle(new ObjectDeletedEvent(object: $this->object(uuid: 'uuid-a')));

		$this->addToAssertionCount(count: 1);
	}//end testAFailingChunkStoreDoesNotBlockTheDeletion()
}//end class
