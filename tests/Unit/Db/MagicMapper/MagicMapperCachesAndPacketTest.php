<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of four MagicMapper methods no test called: the static cache
 * seams setTableExistsCache / unsetTableExistsCache / setRegSchemaTableCache
 * (write and drop one key, cleared again by clearAllStaticCaches), and
 * getMaxAllowedPacketSize (16 MiB off MySQL without asking the database, the
 * server's value on MySQL, 16 MiB with a warning when the probe fails).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCache;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

class MagicMapperCachesAndPacketTest extends TestCase
{
    protected function tearDown(): void
    {
        MagicMapper::clearAllStaticCaches();
        parent::tearDown();
    }

    private function cache(string $name): array
    {
        return (new ReflectionProperty(MagicTableCache::class, $name))->getValue();
    }

    public function testCacheSeamsWriteAndDropOneKey(): void
    {
        MagicMapper::clearAllStaticCaches();

        MagicMapper::setTableExistsCache('4_9', 1700000000);
        MagicMapper::setTableExistsCache('4_10', 1700000001);
        MagicMapper::setRegSchemaTableCache('4_9', 'openregister_table_4_9');
        $this->assertSame(['4_9' => 1700000000, '4_10' => 1700000001], $this->cache('existsAt'));
        $this->assertSame(['4_9' => 'openregister_table_4_9'], $this->cache('tableNames'));

        MagicMapper::unsetTableExistsCache('4_9');
        MagicMapper::unsetTableExistsCache('never-set');
        $this->assertSame(['4_10' => 1700000001], $this->cache('existsAt'));

        MagicMapper::clearAllStaticCaches();
        $this->assertSame([], $this->cache('existsAt'));
        $this->assertSame([], $this->cache('tableNames'));
    }

    private function mapper(IDBConnection $db, LoggerInterface $logger): MagicMapper
    {
        $mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(MagicMapper::class, 'db'))->setValue($mapper, $db);
        (new ReflectionProperty(MagicMapper::class, 'logger'))->setValue($mapper, $logger);
        return $mapper;
    }

    public function testPacketSizeIsOnlyProbedOnMysql(): void
    {
        $postgres = $this->createMock(IDBConnection::class);
        $postgres->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_POSTGRES);
        $postgres->expects($this->never())->method('executeQuery');
        $this->assertSame(16777216, $this->mapper($postgres, $this->createStub(LoggerInterface::class))->getMaxAllowedPacketSize());

        $result = $this->createStub(IResult::class);
        $result->method('fetch')->willReturn(['Variable_name' => 'max_allowed_packet', 'Value' => '67108864']);
        $mysql = $this->createMock(IDBConnection::class);
        $mysql->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
        $mysql->expects($this->once())->method('executeQuery')->with("SHOW VARIABLES LIKE 'max_allowed_packet'")->willReturn($result);
        $this->assertSame(67108864, $this->mapper($mysql, $this->createStub(LoggerInterface::class))->getMaxAllowedPacketSize());
    }

    public function testAFailedProbeFallsBackWithAWarning(): void
    {
        $mysql = $this->createStub(IDBConnection::class);
        $mysql->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_MYSQL);
        $mysql->method('executeQuery')->willThrowException(new RuntimeException('denied'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            $this->stringContains('max_allowed_packet'),
            $this->callback(static fn (array $context): bool => $context['error'] === 'denied')
        );

        $this->assertSame(16777216, $this->mapper($mysql, $logger)->getMaxAllowedPacketSize());
    }
}
