<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MagicTableHandler branches no test reached: a table whose columns another
 * caller verified between the hoisted fast-path check and the existing-table
 * check, and listing the magic tables on SQLite through sqlite_master.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
class MagicTableHandlerRemainingBranchesTest extends TestCase
{
    protected function setUp(): void
    {
        MagicMapper::clearAllStaticCaches();
    }

    protected function tearDown(): void
    {
        MagicMapper::clearAllStaticCaches();
    }

    private function handler(MagicMapperInterface $magicMapper, ?IDBConnection $db = null): MagicTableHandler
    {
        return new MagicTableHandler(
            sql: new MagicTableSql(
                db: $db ?? $this->createStub(IDBConnection::class),
                config: $this->createStub(IConfig::class),
                logger: $this->createStub(LoggerInterface::class)
            ),
            appConfig: $this->createStub(IAppConfig::class),
            magicMapper: $magicMapper
        );
    }

    private function register(int $id): Register
    {
        $register = new Register();
        $register->id = $id;
        return $register;
    }

    private function schema(int $id): Schema
    {
        $schema = new Schema();
        $schema->id = $id;
        return $schema;
    }

    public function testColumnsVerifiedByAnotherCallerMeanwhileNeedNoSync(): void
    {
        $magicMapper = $this->createMock(MagicMapperInterface::class);
        $magicMapper->method('getCacheKey')->willReturn('3_5');
        // First answer (hoisted check): changed; second (existing-table check): unchanged.
        $magicMapper->expects($this->exactly(2))->method('hasRegisterSchemaChanged')->willReturnOnConsecutiveCalls(true, false);
        $magicMapper->method('checkTableExistsInDatabase')->willReturn(true);
        $magicMapper->expects($this->never())->method('buildTableColumnsFromSchema');
        $magicMapper->expects($this->never())->method('createTableForRegisterSchema');
        MagicMapper::setTableColumnsVerified(cacheKey: '3_5');

        $target = new MagicTableTarget(register: $this->register(3), schema: $this->schema(5));

        $this->assertTrue($this->handler($magicMapper)->ensureTargetTable($target));
        $this->assertSame(MagicMapper::TABLE_PREFIX . '3_5', $target->tableName);
    }

    public function testOnSqliteTheTablesAreListedFromSqliteMaster(): void
    {
        $result = $this->createStub(IResult::class);
        $result->method('fetchAll')->willReturn([
            ['table_name' => 'oc_openregister_table_4_9'],
            ['table_name' => 'oc_openregister_table_notnumeric'],
        ]);
        $stmt = $this->createMock(IPreparedStatement::class);
        $stmt->expects($this->once())->method('execute')->with(['oc_openregister_table_%'])->willReturn($result);
        $db = $this->createMock(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new SqlitePlatform());
        $db->expects($this->once())->method('prepare')
            ->with($this->stringContains('sqlite_master'))
            ->willReturn($stmt);
        $magicMapper = $this->createMock(MagicMapperInterface::class);
        $magicMapper->method('getCacheKey')->with(4, 9)->willReturn('4_9');

        $tables = $this->handler($magicMapper, $db)->getExistingRegisterSchemaTables();

        $this->assertSame([['registerId' => 4, 'schemaId' => 9, 'tableName' => 'oc_openregister_table_4_9']], $tables);
        $this->assertNotNull(MagicMapper::getTableExistsCache(key: '4_9'));
    }
}
