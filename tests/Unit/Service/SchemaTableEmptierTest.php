<?php

/**
 * Unit tests for SchemaTableEmptier: the audit-then-empty step of a whole-table schema deletion.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\SchemaDefinitionMappers;
use OCA\OpenRegister\Service\SchemaDeletionService;
use OCA\OpenRegister\Service\SchemaDeletionStores;
use OCA\OpenRegister\Service\SchemaObjectPorts;
use OCA\OpenRegister\Service\SchemaTableEmptier;
use OCA\OpenRegister\Service\TableDeletionRun;
use OCA\OpenRegister\Tests\Unit\Service\Support\FileGuardOnlyAccess;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each test pins one thing the emptier promises: a missing table is skipped, every object is audited with its
 * snapshot before the table is emptied, the run's hardDelete picks the delete, and a held row stops every pair.
 */
class SchemaTableEmptierTest extends TestCase {

	private const REGISTER_ID = 7;

	/** @var MagicMapper&MockObject */
	private MagicMapper $tables;

	/** @var AuditTrailMapper&MockObject */
	private AuditTrailMapper $audit;

	/** @var array<int, ObjectEntity[]> Rows per schema id; a schema without an entry has no table. */
	private array $rows = [];

	/** @var ObjectAuditEntry[] */
	private array $written = [];

	private SchemaTableEmptier $emptier;

	protected function setUp(): void {
		parent::setUp();

		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_SQLITE);

		$this->tables = $this->createMock(MagicMapper::class);
		$this->tables->method('tableExistsForRegisterSchema')->willReturnCallback(
			fn (Register $register, Schema $schema): bool => isset($this->rows[(int)$schema->getId()])
		);
		$this->tables->method('findAllInRegisterSchemaTable')->willReturnCallback(
			fn (RegisterSchema $table, ListQuery $listing): array => array_slice(
				($this->rows[(int)$table->schema->getId()] ?? []),
				(int)$listing->offset,
				$listing->limitOrNull()
			)
		);

		$this->audit = $this->createMock(AuditTrailMapper::class);
		$this->audit->method('writeObjectEvent')->willReturnCallback(
			function (ObjectAuditEntry $entry): void {
				$this->written[] = $entry;
			}
		);

		$stores = new SchemaDeletionStores(
			objects: new SchemaObjectPorts(tables: $this->tables, reader: $this->tables, access: new FileGuardOnlyAccess()),
			definitions: new SchemaDefinitionMappers(
				registerMapper: $this->createMock(RegisterMapper::class),
				schemaMapper: $this->createMock(SchemaMapper::class)
			),
			auditTrailMapper: $this->audit
		);

		$this->emptier = new SchemaTableEmptier(db: $db, stores: $stores);
	}//end setUp()

	public function testAPairWithoutATableIsSkippedWithoutAuditOrDelete(): void {
		$schema = $this->schema(id: 42, uuids: null);
		$this->tables->expects($this->never())->method('softDeleteAllIn');
		$this->tables->expects($this->never())->method('hardDeleteAllIn');

		$result = $this->emptier->emptyPair(run: $this->deletionRun(hardDelete: false), schema: $schema);

		$this->assertSame(['deleted_count' => 0, 'deleted_uuids' => []], $result);
		$this->assertSame([], $this->written);
	}//end testAPairWithoutATableIsSkippedWithoutAuditOrDelete()

	public function testEveryObjectIsAuditedWithItsSnapshotBeforeASoftDelete(): void {
		$schema = $this->schema(id: 42, uuids: ['a-1', 'a-2']);
		$this->tables->expects($this->never())->method('hardDeleteAllIn');
		$this->tables->expects($this->once())->method('softDeleteAllIn')->willReturnCallback(
			function (RegisterSchema $table): int {
				// The audit is written before the table is emptied: the snapshot is unrecoverable afterwards.
				$this->assertCount(2, $this->written);
				$this->assertSame(42, (int)$table->schema->getId());
				$this->assertSame(self::REGISTER_ID, (int)$table->register->getId());

				return 2;
			}
		);

		$result = $this->emptier->emptyPair(run: $this->deletionRun(hardDelete: false), schema: $schema);

		$this->assertSame(['deleted_count' => 2, 'deleted_uuids' => ['a-1', 'a-2']], $result);
		$first = $this->written[0];
		$this->assertSame(SchemaDeletionService::ACTION_CASCADE_DELETE, $first->action);
		$this->assertSame('a-1', $first->object->getUuid());
		$this->assertSame('a-1', $first->context['snapshot']['name']);
		$this->assertSame('admin', $first->context['triggeredBy']);
		$this->assertFalse($first->context['hardDelete']);
		$this->assertSame(
			['triggerSchema' => 'schema-42', 'triggerSchemaId' => 42, 'registerId' => self::REGISTER_ID],
			$first->context['cascadeContext']
		);
	}//end testEveryObjectIsAuditedWithItsSnapshotBeforeASoftDelete()

	public function testAHardDeleteRunEmptiesTheTableForGood(): void {
		$schema = $this->schema(id: 42, uuids: ['a-1']);
		$this->tables->expects($this->never())->method('softDeleteAllIn');
		$this->tables->expects($this->once())->method('hardDeleteAllIn')->willReturn(1);

		$result = $this->emptier->emptyPair(run: $this->deletionRun(hardDelete: true), schema: $schema);

		$this->assertSame(1, $result['deleted_count']);
		$this->assertTrue($this->written[0]->context['hardDelete']);
	}//end testAHardDeleteRunEmptiesTheTableForGood()

	public function testEveryPairIsEmptiedAndTheTotalsAdd(): void {
		$first  = $this->schema(id: 42, uuids: ['a-1', 'a-2']);
		$second = $this->schema(id: 43, uuids: ['b-1']);
		$absent = $this->schema(id: 44, uuids: null);
		$this->tables->method('softDeleteAllIn')->willReturnCallback(
			fn (RegisterSchema $table): int => count($this->rows[(int)$table->schema->getId()])
		);

		$result = $this->emptier->emptyPairs(run: $this->deletionRun(hardDelete: false), schemas: [$first, $second, $absent]);

		$this->assertSame(['deleted_count' => 3, 'deleted_uuids' => ['a-1', 'a-2', 'b-1']], $result);
		$this->assertCount(3, $this->written);
	}//end testEveryPairIsEmptiedAndTheTotalsAdd()

	public function testALockedRowInALaterPairStopsEveryPairBeforeAnythingIsDeleted(): void {
		$first  = $this->schema(id: 42, uuids: ['a-1']);
		$second = $this->schema(id: 43, uuids: ['b-1']);
		$this->rows[43][0]->setLocked(['kind' => ObjectEntity::LOCK_KIND_USER, 'user' => 'bob']);
		$this->tables->expects($this->never())->method('softDeleteAllIn');

		try {
			$this->emptier->emptyPairs(run: $this->deletionRun(hardDelete: false), schemas: [$first, $second]);
			$this->fail('a locked row must refuse the whole deletion');
		} catch (LockedException) {
			$this->assertSame([], $this->written);
		}
	}//end testALockedRowInALaterPairStopsEveryPairBeforeAnythingIsDeleted()

	private function deletionRun(bool $hardDelete): TableDeletionRun {
		return new TableDeletionRun(register: $this->withId(new Register(), self::REGISTER_ID), hardDelete: $hardDelete, triggeredBy: 'admin');
	}//end deletionRun()

	/**
	 * @param string[]|null $uuids The table's rows, or null when the pair has no table.
	 */
	private function schema(int $id, ?array $uuids): Schema {
		$schema = $this->withId(new Schema(), $id);
		$schema->setSlug('schema-' . $id);
		if ($uuids === null) {
			return $schema;
		}

		$this->rows[$id] = array_map(
			static function (string $uuid) use ($id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid($uuid);
				$object->setRegister((string)self::REGISTER_ID);
				$object->setSchema((string)$id);
				$object->setObject(['name' => $uuid]);

				return $object;
			},
			$uuids
		);

		return $schema;
	}//end schema()

	private function withId(object $entity, int $id): mixed {
		$property = (new ReflectionClass($entity))->getProperty('id');
		$property->setAccessible(true);
		$property->setValue($entity, $id);

		return $entity;
	}//end withId()
}//end class
