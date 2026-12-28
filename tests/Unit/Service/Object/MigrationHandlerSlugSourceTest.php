<?php

/**
 * MigrationHandler::migrateObjects() accepts a source register and schema given by slug.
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
 * The ownership check compares the object's stored register and schema with the ids of the
 * loaded source entities, whatever form the caller named them in.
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
class MigrationHandlerSlugSourceTest extends TestCase {

	use BuildsMigrationHandler;

	/**
	 * Objects updated by the mapper double.
	 *
	 * @var list<ObjectEntity>
	 */
	private array $updated = [];

	/**
	 * A slug source register and schema migrate an object that lives in them.
	 *
	 * @return void
	 */
	public function testSlugSourceMigratesAnObjectThatLivesThere(): void {
		$report = $this->migrate(sourceRegister: 'src-register', sourceSchema: 'src-schema', register: '1', schema: '2');

		$this->assertSame(1, $report['statistics']['objectsMigrated']);
		$this->assertSame(0, $report['statistics']['objectsFailed']);
		$this->assertSame([], $report['errors']);
		$this->assertCount(1, $this->updated);
		$this->assertSame('30', $this->updated[0]->getRegister());
		$this->assertSame('40', $this->updated[0]->getSchema());
	}//end testSlugSourceMigratesAnObjectThatLivesThere()

	/**
	 * Id sources keep working.
	 *
	 * @return void
	 */
	public function testIdSourceMigratesAnObjectThatLivesThere(): void {
		$report = $this->migrate(sourceRegister: 1, sourceSchema: '2', register: '1', schema: '2');

		$this->assertSame(1, $report['statistics']['objectsMigrated']);
		$this->assertCount(1, $this->updated);
	}//end testIdSourceMigratesAnObjectThatLivesThere()

	/**
	 * A slug source still refuses an object stored in another register or schema.
	 *
	 * @return void
	 */
	public function testSlugSourceRefusesAnObjectThatLivesElsewhere(): void {
		foreach ([['7', '2'], ['1', '8']] as [$register, $schema]) {
			$this->updated = [];
			$report = $this->migrate(sourceRegister: 'src-register', sourceSchema: 'src-schema', register: $register, schema: $schema);

			$this->assertSame(0, $report['statistics']['objectsMigrated']);
			$this->assertSame(1, $report['statistics']['objectsFailed']);
			$this->assertStringContainsString('does not belong', $report['errors'][0]);
			$this->assertSame([], $this->updated);
		}
	}//end testSlugSourceRefusesAnObjectThatLivesElsewhere()

	/**
	 * Migrate one object stored in the given register and schema.
	 *
	 * @param string|int $sourceRegister The source register as requested.
	 * @param string|int $sourceSchema   The source schema as requested.
	 * @param string     $register       The register the object is stored in.
	 * @param string     $schema         The schema the object is stored in.
	 *
	 * @return array<string, mixed> The migration report.
	 */
	private function migrate(string|int $sourceRegister, string|int $sourceSchema, string $register, string $schema): array {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setName('One');
		$object->setRegister($register);
		$object->setSchema($schema);
		$object->setObject(['title' => 'T']);

		$entities = [
			'register' => ['src-register' => 1, '1' => 1, 'target' => 30],
			'schema'   => ['src-schema' => 2, '2' => 2, 'target' => 40],
		];
		$utility = $this->createMock(UtilityHandler::class);
		$utility->method('normalizeEntity')->willReturnCallback(
			static function ($entity, string $type) use ($entities) {
				$loaded = new Register();
				if ($type === 'schema') {
					$loaded = new Schema();
				}

				$loaded->setId($entities[$type][(string) $entity]);
				return $loaded;
			}
		);

		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('findMultiple')->willReturn([$object]);
		$mapper->method('findInRegisterSchemaTable')->willReturn($object);
		$mapper->method('update')->willReturnCallback(
			function (ObjectEntity $entity): ObjectEntity {
				$this->updated[] = $entity;
				return $entity;
			}
		);

		$dataManip = $this->createMock(DataManipulationHandler::class);
		$dataManip->method('mapObjectProperties')->willReturn(['title' => 'T']);

		$handler = $this->migrationHandler(mapper: $mapper, utility: $utility, dataManip: $dataManip);

		return $handler->migrateObjects(
			migration: new ObjectMigration(
				source: new RegisterSchemaRef(register: $sourceRegister, schema: $sourceSchema),
				target: new RegisterSchemaRef(register: 'target', schema: 'target'),
				objectIds: ['u-1'],
				mapping: ['title' => 'title']
			)
		);
	}//end migrate()
}//end class
