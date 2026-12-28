<?php

/**
 * MigrationHandler::migrateObjects() reports an object as not found only when neither its uuid nor its id was returned.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\DataManipulationHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A requested id matches a found object by uuid or by id, whether it arrives as a string or an int.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\MigrationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationSide::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MoveAddress::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MoveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectMove::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPreWriteObjectEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectMigration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\FileWriteGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationMapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationStorage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectChangeRecording::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
class MigrationHandlerNotFoundIdTest extends TestCase {

	use BuildsMigrationHandler;

	/**
	 * An object requested by uuid and by its id as a string is migrated once and not reported missing.
	 *
	 * @return void
	 */
	public function testStringIdOfAFoundObjectIsNotReportedMissing(): void {
		$report = $this->migrate(objectIds: ['u-1', '12']);

		$this->assertSame(1, $report['statistics']['objectsMigrated']);
		$this->assertSame(0, $report['statistics']['objectsFailed']);
		$this->assertSame([], $report['errors']);
		$this->assertSame([], $report['warnings']);
		$this->assertCount(1, $report['details']);
	}//end testStringIdOfAFoundObjectIsNotReportedMissing()

	/**
	 * An int id of a found object is not reported missing either.
	 *
	 * @return void
	 */
	public function testIntIdOfAFoundObjectIsNotReportedMissing(): void {
		$report = $this->migrate(objectIds: ['u-1', 12]);

		$this->assertSame(0, $report['statistics']['objectsFailed']);
		$this->assertCount(1, $report['details']);
	}//end testIntIdOfAFoundObjectIsNotReportedMissing()

	/**
	 * Ids that match nothing found are still reported missing, each once.
	 *
	 * @return void
	 */
	public function testIdsThatMatchNothingAreReportedMissing(): void {
		$report = $this->migrate(objectIds: ['u-1', '13', 'u-2', '1']);

		$this->assertSame(1, $report['statistics']['objectsMigrated']);
		$this->assertSame(3, $report['statistics']['objectsFailed']);
		$this->assertSame(
			[
				'Failed to migrate object 13: Object not found',
				'Failed to migrate object u-2: Object not found',
				'Failed to migrate object 1: Object not found',
			],
			$report['errors']
		);
	}//end testIdsThatMatchNothingAreReportedMissing()

	/**
	 * Migrate the requested ids, of which the mapper finds one object (uuid u-1, id 12).
	 *
	 * @param array<int, string|int> $objectIds The ids as requested.
	 *
	 * @return array<string, mixed> The migration report.
	 */
	private function migrate(array $objectIds): array {
		$object = new ObjectEntity();
		$object->setId(12);
		$object->setUuid('u-1');
		$object->setName('One');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => 'T']);

		$ids = ['register' => ['1' => 1, 'target' => 30], 'schema' => ['2' => 2, 'target' => 40]];
		$utility = $this->createMock(UtilityHandler::class);
		$utility->method('normalizeEntity')->willReturnCallback(
			static function ($entity, string $type) use ($ids) {
				$loaded = new Register();
				if ($type === 'schema') {
					$loaded = new Schema();
				}

				$loaded->setId($ids[$type][(string) $entity]);
				return $loaded;
			}
		);

		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('findMultiple')->willReturn([$object]);
		$mapper->method('findInRegisterSchemaTable')->willReturn($object);
		$mapper->method('update')->willReturnArgument(0);

		$dataManip = $this->createMock(DataManipulationHandler::class);
		$dataManip->method('mapObjectProperties')->willReturn(['title' => 'T']);

		$handler = $this->migrationHandler(mapper: $mapper, utility: $utility, dataManip: $dataManip);

		return $handler->migrateObjects(
			migration: new ObjectMigration(
				source: new RegisterSchemaRef(register: '1', schema: '2'),
				target: new RegisterSchemaRef(register: 'target', schema: 'target'),
				objectIds: $objectIds,
				mapping: ['title' => 'title']
			)
		);
	}//end migrate()
}//end class
