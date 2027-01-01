<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether a magic table already has a unique `_uuid` index, read from a real
 * Doctrine schema, and the statement that adds one. Before this only the
 * repair step and the command that use it were tested, with it mocked.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use OCA\OpenRegister\Service\Object\UniqueUuidIndex;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UniqueUuidIndexTest extends TestCase
{
    private function index(Schema $schema, (IDBConnection&MockObject)|null $db = null): UniqueUuidIndex
    {
        $db ??= $this->createMock(IDBConnection::class);
        $db->method('createSchema')->willReturn($schema);
        $config = $this->createMock(IConfig::class);
        $config->method('getSystemValueString')->with('dbtableprefix', 'oc_')->willReturn('nc_');

        return new UniqueUuidIndex($db, $config);
    }

    private function table(Schema $schema, string $name): Table
    {
        $table = $schema->createTable($name);
        $table->addColumn('id', 'integer');
        $table->addColumn('_uuid', 'string', ['notnull' => false]);
        $table->addColumn('_name', 'string', ['notnull' => false]);

        return $table;
    }

    public function testAUniqueIndexOnUuidAloneCounts(): void
    {
        $schema = new Schema();
        $this->table($schema, 'nc_openregister_table_1_2')->addUniqueIndex(['_uuid'], 'uuid_uidx');

        self::assertTrue($this->index($schema)->isUnique('openregister_table_1_2'));
    }

    public function testAPrimaryKeyOnUuidCounts(): void
    {
        $schema = new Schema();
        $this->table($schema, 'nc_openregister_table_1_2')->setPrimaryKey(['_uuid']);

        self::assertTrue($this->index($schema)->isUnique('openregister_table_1_2'));
    }

    public function testAPlainOrCompositeIndexDoesNotCount(): void
    {
        $schema = new Schema();
        $table  = $this->table($schema, 'nc_openregister_table_1_2');
        $table->addIndex(['_uuid'], 'uuid_idx');
        $table->addUniqueIndex(['_uuid', '_name'], 'uuid_name_uidx');
        $table->setPrimaryKey(['id']);

        self::assertFalse($this->index($schema)->isUnique('openregister_table_1_2'));
    }

    public function testATableOutsideTheSchemaIsAnError(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Table nc_openregister_table_9_9 is not in the database schema');

        $this->index(new Schema())->isUnique('openregister_table_9_9');
    }

    public function testTheSchemaIsReadOncePerInstance(): void
    {
        $schema = new Schema();
        $this->table($schema, 'nc_a');
        $this->table($schema, 'nc_b');
        $db = $this->createMock(IDBConnection::class);
        $db->expects(self::once())->method('createSchema')->willReturn($schema);

        $index = $this->index($schema, $db);
        $index->isUnique('a');
        $index->isUnique('b');
    }

    public function testAddCreatesTheUniqueIndexOnThePrefixedTable(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects(self::once())->method('executeStatement')
            ->with('CREATE UNIQUE INDEX openregister_table_1_2_uuid_uidx ON nc_openregister_table_1_2 (_uuid)');

        $this->index(new Schema(), $db)->add('openregister_table_1_2');
    }
}
