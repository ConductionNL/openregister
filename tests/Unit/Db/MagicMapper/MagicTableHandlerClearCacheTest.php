<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of MagicTableHandler::clearCache, which no test called: with
 * both ids only that register+schema's table cache is invalidated; with
 * either id missing every MagicMapper cache is cleared and no single key is.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MagicTableHandlerClearCacheTest extends TestCase
{
    private function handler(MagicMapperInterface&MockObject $magicMapper, LoggerInterface $logger): MagicTableHandler
    {
        return new MagicTableHandler(
            sql: new MagicTableSql(db: $this->createStub(IDBConnection::class), config: $this->createStub(IConfig::class), logger: $logger),
            appConfig: $this->createStub(IAppConfig::class),
            magicMapper: $magicMapper
        );
    }

    public function testBothIdsInvalidateOneTable(): void
    {
        $magicMapper = $this->createMock(MagicMapperInterface::class);
        $magicMapper->expects($this->once())->method('getCacheKey')->with(4, 9)->willReturn('4_9');
        $magicMapper->expects($this->once())->method('invalidateTableCache')->with('4_9');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with(
            $this->stringContains('for register+schema'),
            $this->callback(static fn (array $context): bool => $context['cacheKey'] === '4_9')
        );

        $this->handler($magicMapper, $logger)->clearCache(4, 9);
    }

    public function testAMissingIdClearsEverything(): void
    {
        $magicMapper = $this->createMock(MagicMapperInterface::class);
        $magicMapper->expects($this->never())->method('invalidateTableCache');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly(3))->method('debug')->with($this->stringContains('Cleared all MagicMapper caches'));
        $handler = $this->handler($magicMapper, $logger);

        $handler->clearCache();
        $handler->clearCache(4, null);
        $handler->clearCache(null, 9);
    }
}
