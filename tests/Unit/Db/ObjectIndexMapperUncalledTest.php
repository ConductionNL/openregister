<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of the ObjectIndexMapper methods no test called:
 * markIncomplete (the complete flag goes to '0' and the backfill cursor is
 * dropped; a config failure is logged and the warning still goes out),
 * setSlug (only for a magic table name; one update of that row's slug; a
 * failure marks the index incomplete instead of throwing) and resync (only
 * for a magic table name; a failed sync marks the index incomplete).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ObjectIndexMapperUncalledTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function logged(string $needle): bool
    {
        foreach ($this->queryLog as $line) {
            if (str_contains($line, $needle) === true) {
                return true;
            }
        }

        return false;
    }

    private function config(bool $expectIncomplete): IAppConfig
    {
        $times = $this->never();
        if ($expectIncomplete === true) {
            $times = $this->once();
        }

        $config = $this->createMock(IAppConfig::class);
        $config->expects($times)->method('setValueString')
            ->with('openregister', ObjectIndexMapper::COMPLETE_KEY, '0')->willReturn(true);
        $config->expects(clone $times)->method('deleteKey')
            ->with('openregister', ObjectIndexMapper::CURSOR_KEY);
        return $config;
    }

    public function testMarkIncompleteDropsTheFlagAndTheCursor(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');
        $logger->expects($this->once())->method('warning')->with($this->anything(), ['reason' => 'test']);

        (new ObjectIndexMapper($this->createStub(IDBConnection::class), new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->config(true), $logger)))->markIncomplete('test');
    }

    public function testMarkIncompleteStillWarnsWhenConfigFails(): void
    {
        $config = $this->createStub(IAppConfig::class);
        $config->method('setValueString')->willThrowException(new RuntimeException('locked'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with($this->stringContains('locked'));
        $logger->expects($this->once())->method('warning');

        (new ObjectIndexMapper($this->createStub(IDBConnection::class), new \OCA\OpenRegister\Db\ObjectIndexMapperServices($config, $logger)))->markIncomplete('x');
    }

    public function testSetSlugUpdatesOneRowOfAMagicTable(): void
    {
        $this->queryLog = [];
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->once())->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        $db->method('inTransaction')->willReturn(false);
        $db->expects($this->never())->method('beginTransaction');
        $mapper = new ObjectIndexMapper($db, new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->config(false), $this->createStub(LoggerInterface::class)));

        $mapper->setSlug('openregister_table_4_9', 'u-1', 'mijn-zaak');

        $this->assertTrue($this->logged('update(' . ObjectIndexMapper::TABLE . ','));
        $this->assertTrue($this->logged('= 4, 1'));
        $this->assertTrue($this->logged('= mijn-zaak'));
        $this->assertTrue($this->logged('= ["u-1"]'));
        $this->assertTrue($this->logged('executeStatement()'));
    }

    public function testSetSlugIgnoresOtherTablesAndMarksIncompleteOnFailure(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->never())->method('getQueryBuilder');
        (new ObjectIndexMapper($db, new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->config(false), $this->createStub(LoggerInterface::class))))->setSlug('oc_users', 'u', 's');

        $failing = $this->createStub(IDBConnection::class);
        $failing->method('getQueryBuilder')->willThrowException(new RuntimeException('gone'));
        $mapper = new ObjectIndexMapper($failing, new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->config(true), $this->createStub(LoggerInterface::class)));
        $mapper->setSlug('openregister_table_4_9', 'u-1', null);
    }

    public function testResyncMarksIncompleteWhenTheSyncFails(): void
    {
        $ignored = $this->createMock(IDBConnection::class);
        $ignored->expects($this->never())->method('beginTransaction');
        (new ObjectIndexMapper($ignored, new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->config(false), $this->createStub(LoggerInterface::class))))->resync('openregister_registers');

        $db = $this->createStub(IDBConnection::class);
        $db->method('beginTransaction')->willThrowException(new RuntimeException('no connection'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with($this->stringContains('resync failed: no connection'), ['table' => 'openregister_table_4_9']);
        $logger->expects($this->once())->method('warning')
            ->with($this->anything(), ['reason' => 'resync of openregister_table_4_9 failed']);

        (new ObjectIndexMapper($db, new \OCA\OpenRegister\Db\ObjectIndexMapperServices($this->config(true), $logger)))->resync('openregister_table_4_9');
    }
}
