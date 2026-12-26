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
use PHPUnit\Framework\TestCase;

/**
 * An unknown target schema stops the migration before any object is read.
 *
 * @covers \OCA\OpenRegister\Service\Object\MigrationHandler
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Service\Object\MigrationRun
 * @uses   \OCA\OpenRegister\Service\Object\MigrationSide
 * @uses   \OCA\OpenRegister\Service\Object\MigrationMapping
 * @uses   \OCA\OpenRegister\Service\Object\MigrationStorage
 * @uses   \OCA\OpenRegister\Service\Object\MoveObject
 * @uses   \OCA\OpenRegister\Service\Object\MoveFitErrors
 * @uses   \OCA\OpenRegister\Service\Object\ObjectChangeRecording
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ObjectMigration
 * @uses   \OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef
 */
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
