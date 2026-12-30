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
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RelationCascadeHandlerCoverageTest extends TestCase {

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
