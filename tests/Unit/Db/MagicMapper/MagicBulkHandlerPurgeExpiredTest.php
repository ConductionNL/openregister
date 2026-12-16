<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of MagicBulkHandler::purgeExpiredRows, which no test called:
 * unreadable columns skip the purge with a warning and delete nothing; a
 * readable table deletes only this register+schema's rows whose `_expires`
 * has passed, keeps rows under any holding column the table actually has
 * (archived, frozen, locked, retention), and resyncs the object index only
 * when something was purged.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\DateTimeNormalizerInterface;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class MagicBulkHandlerPurgeExpiredTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function table(): RegisterSchema
    {
        $register = new Register();
        $register->setId(4);
        $schema = new Schema();
        $schema->setId(9);
        return new RegisterSchema($register, $schema);
    }

    private function logged(string $needle): bool
    {
        foreach ($this->queryLog as $line) {
            if (str_contains($line, $needle) === true) {
                return true;
            }
        }

        return false;
    }

    private function handler(IDBConnection $db, LoggerInterface $logger, ?ObjectIndexMapper $index): MagicBulkHandler
    {
        $config = $this->createStub(IConfig::class);
        $config->method('getSystemValue')->willReturn('oc_');

        return new MagicBulkHandler(
            new MagicTableSql(db: $db, config: $config, logger: $logger),
            $this->createStub(DateTimeNormalizerInterface::class),
            $index
        );
    }

    public function testUnreadableColumnsSkipThePurge(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->method('getDatabasePlatform')->willThrowException(new RuntimeException('gone'));
        $db->expects($this->never())->method('getQueryBuilder');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($this->stringContains('Skipped the expiry purge'));

        $this->assertSame(0, $this->handler($db, $logger, null)->purgeExpiredRows($this->table(), 'openregister_table_4_9'));
    }

    public function testDeletesExpiredRowsKeepingHeldOnesAndResyncs(): void
    {
        $this->queryLog = [];
        $rows = [['Field' => '_expires'], ['Field' => '_locked'], ['Field' => '_retention'], false];
        $statement = $this->createStub(IPreparedStatement::class);
        $statement->method('fetch')->willReturnCallback(static function () use (&$rows): mixed {
            return array_shift($rows);
        });
        $db = $this->createStub(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
        $db->method('prepare')->willReturn($statement);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        $index = $this->createMock(ObjectIndexMapper::class);
        $index->expects($this->once())->method('resync')->with('openregister_table_4_9');

        $purged = $this->handler($db, $this->createStub(LoggerInterface::class), $index)
            ->purgeExpiredRows($this->table(), 'openregister_table_4_9');

        $this->assertSame(1, $purged);
        $this->assertTrue($this->logged('delete(openregister_table_4_9'));
        $this->assertTrue($this->logged('= 4, 1'));
        $this->assertTrue($this->logged('= 9, 1'));
        $this->assertTrue($this->logged('lt(_expires, NOW()'));
        $this->assertTrue($this->logged('isNull(_locked)'));
        $this->assertTrue($this->logged('isNull(_retention)'));
        $this->assertFalse($this->logged('isNull(_archived)'));
        $this->assertFalse($this->logged('isNull(_frozen)'));
    }
    public function testPostgresReadsTheColumnsFromTheCatalogueWithThePrefixedName(): void
    {
        $this->queryLog = [];
        $rows = [['column_name' => '_expires'], ['column_name' => '_frozen'], false];
        $statement = $this->createMock(IPreparedStatement::class);
        $statement->method('fetch')->willReturnCallback(static function () use (&$rows): mixed {
            return array_shift($rows);
        });
        $statement->expects($this->once())->method('execute')->with(['oc_openregister_table_4_9']);
        $db = $this->createMock(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $db->expects($this->once())->method('prepare')
            ->with($this->logicalAnd($this->stringContains('FROM information_schema.columns'), $this->stringContains("table_schema = 'public'")))
            ->willReturn($statement);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

        $purged = $this->handler($db, $this->createStub(LoggerInterface::class), null)
            ->purgeExpiredRows($this->table(), 'openregister_table_4_9');

        $this->assertSame(1, $purged);
        $this->assertTrue($this->logged('isNull(_frozen)'));
        $this->assertFalse($this->logged('isNull(_locked)'));
    }
}
