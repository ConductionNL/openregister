<?php

/**
 * MigrationHandler::migrateObjects() refuses a route whose register or schema cannot be loaded.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Object\DataManipulationHandler;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An unknown target schema stops the migration before any object is read.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\MigrationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationSide::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationMapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationStorage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MoveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectChangeRecording::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectMigration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
class MigrationHandlerUnknownSideTest extends TestCase {

	use BuildsMigrationHandler;

	/**
	 * A side that does not load is refused and no object is looked up.
	 *
	 * @return void
	 */
	public function testAnUnloadableSideIsRefusedBeforeAnyObjectIsRead(): void {
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->expects($this->never())->method('findMultiple');
		$utility = $this->createMock(UtilityHandler::class);
		$utility->method('normalizeEntity')->willReturnCallback(
			static fn ($entity, string $type) => ($type === 'register' || $entity !== 'missing') ? new Register() : null
		);

		$handler = $this->migrationHandler($mapper, $utility, $this->createMock(DataManipulationHandler::class));

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('One or more registers/schemas not found');
		$handler->migrateObjects(
			new ObjectMigration(
				source: new RegisterSchemaRef(register: 'r', schema: 's'),
				target: new RegisterSchemaRef(register: 'r', schema: 'missing'),
				objectIds: ['u-1'],
				mapping: []
			)
		);
	}//end testAnUnloadableSideIsRefusedBeforeAnyObjectIsRead()
}//end class
