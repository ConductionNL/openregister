<?php

/**
 * Unit tests for SchemaCascadeRun: the cascade count, the reclaim of empty tables and the one-transaction delete.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\SchemaCascadeRun;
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
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Schema 42 has tables in registers 7 and 8; register 8 no longer exists. Schema 99 has a table in register 7.
 */
final class SchemaCascadeRunTest extends TestCase {

	private MagicMapper&MockObject $tables;

	private IDBConnection&MockObject $db;

	private LoggerInterface&MockObject $logger;

	private SchemaCascadeRun $cascade;

	protected function setUp(): void {
		parent::setUp();

		$this->tables = $this->createMock(MagicMapper::class);
		$this->tables->method('getAllRegisterSchemaPairs')->willReturn(
			[
				['registerId' => 7, 'schemaId' => 42],
				['registerId' => 8, 'schemaId' => 42],
				['registerId' => 7, 'schemaId' => 99],
			]
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(
			function (int $id): Register {
				if ($id !== 7) {
					throw new RuntimeException('register '.$id.' is gone');
				}

				$register = new Register();
				$register->setId(7);
				return $register;
			}
		);

		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_SQLITE);
		$this->logger = $this->createMock(LoggerInterface::class);

		$stores = new SchemaDeletionStores(
			objects: new SchemaObjectPorts(tables: $this->tables, reader: $this->tables, access: new FileGuardOnlyAccess()),
			definitions: new SchemaDefinitionMappers(
				registerMapper: $registers,
				schemaMapper: $this->createMock(SchemaMapper::class)
			),
			auditTrailMapper: $this->createMock(AuditTrailMapper::class)
		);

		$this->cascade = new SchemaCascadeRun(emptier: new SchemaTableEmptier(db: $this->db, stores: $stores), logger: $this->logger);
	}//end setUp()

	/**
	 * A schema with this id.
	 *
	 * @param int $id The id.
	 *
	 * @return Schema
	 */
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	public function testTheCascadeCountsTheRowsOfThisSchemasTablesAndOneForAnOrphanedTable(): void {
		$this->tables->expects(self::once())->method('countIn')->willReturnCallback(
			function (RegisterSchema $table, array $query): int {
				self::assertSame(7, (int)$table->register->getId());
				self::assertSame(42, (int)$table->schema->getId());
				self::assertSame(['_rbac' => false, '_multitenancy' => false, '_includeDeleted' => true], $query);
				return 5;
			}
		);

		// Five rows in register 7's table, and the table whose register is gone counts as one.
		self::assertSame(6, $this->cascade->countObjectsCascadeWouldDelete(schema: self::schema(id: 42)));
	}//end testTheCascadeCountsTheRowsOfThisSchemasTablesAndOneForAnOrphanedTable()

	public function testAnUnreadableTableCountsAsNonEmpty(): void {
		$this->tables->method('countIn')->willThrowException(new RuntimeException('unreadable'));

		self::assertSame(2, $this->cascade->countObjectsCascadeWouldDelete(schema: self::schema(id: 42)));
	}//end testAnUnreadableTableCountsAsNonEmpty()

	public function testEveryEmptyTableOfTheSchemaIsDropped(): void {
		$this->db->method('tableExists')->willReturn(false);
		$dropped = [];
		$this->tables->expects(self::exactly(2))->method('dropTable')->willReturnCallback(
			function (string $tableName) use (&$dropped): void {
				$dropped[] = $tableName;
			}
		);

		self::assertTrue($this->cascade->dropEmptyTablesForSchema(schema: self::schema(id: 42)));
		self::assertSame(['openregister_table_7_42', 'openregister_table_8_42'], $dropped);
	}//end testEveryEmptyTableOfTheSchemaIsDropped()

	public function testAFailingReclaimIsLoggedAndAnswersFalse(): void {
		$tables = $this->createMock(MagicMapper::class);
		$tables->method('getAllRegisterSchemaPairs')->willThrowException(new RuntimeException('catalogue down'));
		$stores = new SchemaDeletionStores(
			objects: new SchemaObjectPorts(tables: $tables, reader: $tables, access: new FileGuardOnlyAccess()),
			definitions: new SchemaDefinitionMappers(
				registerMapper: $this->createMock(RegisterMapper::class),
				schemaMapper: $this->createMock(SchemaMapper::class)
			),
			auditTrailMapper: $this->createMock(AuditTrailMapper::class)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'[SchemaDeletionService] Could not reclaim magic tables of a deleted schema',
			self::callback(static fn (array $context): bool => $context['schemaId'] === 42 && $context['error'] === 'catalogue down')
		);

		$cascade = new SchemaCascadeRun(emptier: new SchemaTableEmptier(db: $this->db, stores: $stores), logger: $logger);

		self::assertFalse($cascade->dropEmptyTablesForSchema(schema: self::schema(id: 42)));
	}//end testAFailingReclaimIsLoggedAndAnswersFalse()

	public function testAWholeTableDeleteCommitsItsTransaction(): void {
		$this->db->expects(self::once())->method('beginTransaction');
		$this->db->expects(self::once())->method('commit');
		$this->db->expects(self::never())->method('rollBack');
		$run = new TableDeletionRun(register: new Register(), hardDelete: true, triggeredBy: SchemaDeletionService::TRIGGER_SCHEMA_DELETION);

		self::assertSame(['deleted_count' => 0, 'deleted_uuids' => []], $this->cascade->deleteInOneTransaction(run: $run, schemas: []));
	}//end testAWholeTableDeleteCommitsItsTransaction()

	public function testAFailedWholeTableDeleteRollsBackLogsAndRethrows(): void {
		$this->db->expects(self::once())->method('beginTransaction');
		$this->db->method('commit')->willThrowException(new RuntimeException('commit failed'));
		$this->db->expects(self::once())->method('rollBack');
		$this->logger->expects(self::once())->method('error')->with(
			'[SchemaDeletionService] Whole-table delete rolled back',
			self::callback(static fn (array $context): bool => $context['error'] === 'commit failed')
		);
		$register = new Register();
		$register->setId(7);
		$run = new TableDeletionRun(register: $register, hardDelete: true, triggeredBy: SchemaDeletionService::TRIGGER_SCHEMA_DELETION);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('commit failed');
		$this->cascade->deleteInOneTransaction(run: $run, schemas: []);
	}//end testAFailedWholeTableDeleteRollsBackLogsAndRethrows()
}//end class
