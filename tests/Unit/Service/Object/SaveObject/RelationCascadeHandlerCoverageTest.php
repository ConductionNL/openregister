<?php

/**
 * RelationCascadeHandler: nested relation paths, a single nested inversedBy object and the write-back stub.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScan;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\EntityReferenceMatch
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\RelationScan
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class RelationCascadeHandlerCoverageTest extends TestCase {

	private const UUID = '21aab6e0-2177-4920-beb0-391492fed04b';

	/**
	 * Build the handler around the given logger.
	 *
	 * @param LoggerInterface $logger The logger
	 *
	 * @return RelationCascadeHandler
	 */
	private function handler(LoggerInterface $logger): RelationCascadeHandler {
		return new RelationCascadeHandler(
			catalog: new SchemaCatalog(
				registers: $this->createMock(RegisterMapperInterface::class),
				schemas: $this->createMock(SchemaMapperInterface::class),
				tables: $this->createMock(MagicMapperInterface::class)
			),
			logger: $logger
		);
	}//end handler()

	/**
	 * A relation found below a nested level is resolved in place at its dotted path.
	 *
	 * @return void
	 */
	public function testNestedRelationPathIsResolvedInPlace(): void {
		$handler = $this->handler(logger: $this->createMock(LoggerInterface::class));
		$data    = ['c' => ['inner' => ['x/objects/' . self::UUID, 'unresolvable']], 'title' => 'keep'];

		$this->assertSame(['c.inner'], $handler->scanForRelations(new RelationScan(data: $data)));

		$entity = new ObjectEntity();
		$entity->setObject($data);
		$result = $handler->updateObjectRelations($entity, new RelationScan(data: $data))->getObject();

		$this->assertSame([self::UUID], $result['c']['inner']);
		$this->assertSame('keep', $result['title']);
	}//end testNestedRelationPathIsResolvedInPlace()

	/**
	 * A nested relation path whose parent the stored object lacks leaves the object as it is.
	 *
	 * @return void
	 */
	public function testNestedRelationPathWithMissingParentIsSkipped(): void {
		$handler = $this->handler(logger: $this->createMock(LoggerInterface::class));
		$scanned = ['c' => ['inner' => ['x/objects/' . self::UUID]]];

		$entity = new ObjectEntity();
		$entity->setObject(['other' => 'x/objects/' . self::UUID]);
		$result = $handler->updateObjectRelations($entity, new RelationScan(data: $scanned))->getObject();

		$this->assertSame('x/objects/' . self::UUID, $result['other']);
		$this->assertArrayNotHasKey('c', $result);
	}//end testNestedRelationPathWithMissingParentIsSkipped()

	/**
	 * A single nested inversedBy object is handed to the (unimplemented) cascade and kept as it was.
	 *
	 * @return void
	 */
	public function testSingleNestedInversedByObjectIsKeptWhenNothingIsCreated(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[RelationCascadeHandler] Cascade object creation not yet implemented in extracted handler', $this->isType('array'));

		$schema = new Schema();
		$schema->setProperties(['child' => ['inversedBy' => 'parent']]);
		$data = ['child' => ['name' => 'b', 'tags' => ['x']]];

		$this->assertSame($data, $this->handler(logger: $logger)->cascadeObjects($schema, $data));
	}//end testSingleNestedInversedByObjectIsKeptWhenNothingIsCreated()

	/**
	 * The inverse write-back stub logs that it is not implemented and returns the data unchanged.
	 *
	 * @return void
	 */
	public function testInverseWriteBackReturnsDataUnchanged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[RelationCascadeHandler] Inverse relation write-back not yet implemented in extracted handler', $this->isType('array'));

		$data = ['a' => 1, 'b' => ['c']];
		$this->assertSame($data, $this->handler(logger: $logger)->handleInverseRelationsWriteBack($data));
	}//end testInverseWriteBackReturnsDataUnchanged()
}//end class
