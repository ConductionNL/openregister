<?php

/**
 * MagicNotSuppliedColumnTest: an object's `@notSupplied` record survives the magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicNotSuppliedColumn;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Rbac\RuleColumns;
use OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Before the fix a create echoed `@notSupplied` and a read dropped it: the
 * key is not a schema property, so its table had no column for it.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-a-property-records-that-a-value-was-not-supplied-with-a-reason-req-rgc-002
 */
class MagicNotSuppliedColumnTest extends TestCase {

	public function testEveryMagicTableCarriesTheColumn(): void {
		$this->assertArrayHasKey(MagicNotSuppliedColumn::COLUMN, MagicMetadataColumns::all());
		$this->assertSame('json', MagicMetadataColumns::all()[MagicNotSuppliedColumn::COLUMN]['type']);
		$this->assertContains(MagicNotSuppliedColumn::COLUMN, RuleColumns::METADATA);
	}//end testEveryMagicTableCarriesTheColumn()

	public function testTheRecordIsWrittenToItsColumn(): void {
		$row = (new MagicNotSuppliedColumn())->withColumn(
			row: ['_uuid' => 'u-1'],
			objectData: ['naam' => 'Jan', '@notSupplied' => ['bsn' => 'unknown']],
			missingColumns: []
		);

		$this->assertSame('{"bsn":"unknown"}', $row['_not_supplied']);
	}//end testTheRecordIsWrittenToItsColumn()

	public function testABodyWithoutTheKeyClearsAnOlderRecord(): void {
		$row = (new MagicNotSuppliedColumn())->withColumn(
			row: ['_uuid' => 'u-1'],
			objectData: ['naam' => 'Jan', 'bsn' => '999993653'],
			missingColumns: []
		);

		$this->assertArrayHasKey('_not_supplied', $row);
		$this->assertNull($row['_not_supplied']);
	}//end testABodyWithoutTheKeyClearsAnOlderRecord()

	public function testATableWithoutTheColumnKeepsItsRow(): void {
		$row = (new MagicNotSuppliedColumn())->withColumn(
			row: ['_uuid' => 'u-1'],
			objectData: ['@notSupplied' => ['bsn' => 'unknown']],
			missingColumns: ['_archived', '_not_supplied']
		);

		$this->assertSame(['_uuid' => 'u-1'], $row);
	}//end testATableWithoutTheColumnKeepsItsRow()

	public function testANonMapRecordIsNotStored(): void {
		$row = (new MagicNotSuppliedColumn())->withColumn(
			row: [],
			objectData: ['@notSupplied' => 'bsn'],
			missingColumns: []
		);

		$this->assertNull($row['_not_supplied']);
	}//end testANonMapRecordIsNotStored()

	public function testTheRecordReadsBackIntoTheBody(): void {
		[$metadata, $body] = (new MagicNotSuppliedColumn())->intoBody(
			metadata: ['uuid' => 'u-1', 'not_supplied' => '{"bsn":"unknown"}'],
			objectData: ['naam' => 'Jan']
		);

		$this->assertSame(['uuid' => 'u-1'], $metadata);
		$this->assertSame(['naam' => 'Jan', '@notSupplied' => ['bsn' => 'unknown']], $body);
	}//end testTheRecordReadsBackIntoTheBody()

	public function testAnEmptyColumnAddsNothingToTheBody(): void {
		[$metadata, $body] = (new MagicNotSuppliedColumn())->intoBody(
			metadata: ['uuid' => 'u-1', 'not_supplied' => null],
			objectData: ['naam' => 'Jan']
		);

		$this->assertSame(['uuid' => 'u-1'], $metadata);
		$this->assertSame(['naam' => 'Jan'], $body);
	}//end testAnEmptyColumnAddsNothingToTheBody()

	public function testARowWithTheColumnReadsAsAnObjectWithItsRecord(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$handler = new MagicStatisticsHandler(
			sql: new MagicTableSql(db: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class), logger: $logger),
			catalog: new SchemaCatalog(
				registers: $this->createMock(RegisterMapper::class),
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapperInterface::class)
			),
			dateTimeNormalizer: new DateTimeNormalizer($logger),
			schemaTypeConverter: new SchemaTypeConverter()
		);

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string']]);

		$entity = $handler->toObjectEntity(
			[
				'_id' => 1,
				'_uuid' => 'u-1',
				'_register' => 1,
				'_schema' => 1,
				'_not_supplied' => '{"bsn":"unknown"}',
				'naam' => 'Jan',
				'bsn' => null,
			],
			new RegisterSchema($register, $schema)
		);

		$this->assertNotNull($entity);
		$this->assertSame(['bsn' => 'unknown'], $entity->getObject()['@notSupplied'] ?? null);
		$this->assertSame('Jan', $entity->getObject()['naam']);
	}//end testARowWithTheColumnReadsAsAnObjectWithItsRecord()
	public function testABulkRowCarriesTheRecordInTheSameColumn(): void {
		// The bulk path writes every body key to its sanitised column name, and
		// `@notSupplied` sanitises to `_not_supplied`; before the column existed
		// the upsert left it out as an unknown column.
		$logger = $this->createMock(LoggerInterface::class);
		$handler = new MagicBulkHandler(
			sql: new MagicTableSql(db: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class), logger: $logger),
			dateTimeNormalizer: new DateTimeNormalizer($logger)
		);
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(1);
		$schema->setProperties(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string']]);

		$method = new ReflectionMethod(MagicBulkHandler::class, 'preparedRows');
		$method->setAccessible(true);
		$objects = [['uuid' => 'u-1', 'naam' => 'Jan', '@notSupplied' => ['bsn' => 'unknown']]];
		$rows    = $method->invoke($handler, new BulkUpsertCommand(objects: $objects, table: new RegisterSchema(register: $register, schema: $schema), tableName: 't'));

		$this->assertSame('{"bsn":"unknown"}', $rows[0][MagicNotSuppliedColumn::COLUMN]);
	}//end testABulkRowCarriesTheRecordInTheSameColumn()
}//end class
