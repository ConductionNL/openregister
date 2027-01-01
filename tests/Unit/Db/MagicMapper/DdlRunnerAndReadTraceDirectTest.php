<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of MagicDdlRunner::attempt and SchemaReadTrace::record, which
 * no test called: a statement that runs answers true and logs nothing, one
 * that throws answers false and logs the failure's message with its context
 * plus the error; the read trace counts nothing unless the app setting
 * `perf_trace_schema_reads` is '1', and then counts per method and caller.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicDdlFailure;
use OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner;
use OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

class DdlRunnerAndReadTraceDirectTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->setTraceState(counts: [], enabled: null);
        parent::tearDown();
    }

    private function setTraceState(array $counts, ?bool $enabled): void
    {
        (new ReflectionProperty(SchemaReadTrace::class, 'perfCounts'))->setValue(null, $counts);
        (new ReflectionProperty(SchemaReadTrace::class, 'perfTrace'))->setValue(null, $enabled);
    }

    private function traceCounts(): array
    {
        return (new ReflectionProperty(SchemaReadTrace::class, 'perfCounts'))->getValue();
    }

    public function testAttemptAnswersTrueWhenTheStatementRuns(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->once())->method('executeStatement')->with('ALTER TABLE t ADD c INT')->willReturn(0);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $this->assertTrue((new MagicDdlRunner($db, $logger))->attempt('ALTER TABLE t ADD c INT', new MagicDdlFailure('m', [])));
    }

    public function testAttemptLogsAndAnswersFalseWhenTheStatementThrows(): void
    {
        $db = $this->createStub(IDBConnection::class);
        $db->method('executeStatement')->willThrowException(new RuntimeException('duplicate column'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'Could not add column',
            ['column' => 'c', 'error' => 'duplicate column']
        );

        $failure = new MagicDdlFailure('Could not add column', ['column' => 'c']);
        $this->assertFalse((new MagicDdlRunner($db, $logger))->attempt('ALTER TABLE t ADD c INT', $failure));
    }

    public function testRecordCountsNothingWhileTracingIsOff(): void
    {
        $this->setTraceState(counts: [], enabled: null);
        $config = $this->createMock(IAppConfig::class);
        $config->expects($this->once())->method('getValueString')
            ->with('openregister', 'perf_trace_schema_reads', '')->willReturn('');
        $trace = new SchemaReadTrace($config);

        $trace->record('find');
        $trace->record('find');

        $this->assertSame([], $this->traceCounts());
    }

    public function testRecordCountsPerMethodWhenTracingIsOn(): void
    {
        $this->setTraceState(counts: [], enabled: true);
        $trace = new SchemaReadTrace($this->createStub(IAppConfig::class));

        $trace->record('find');
        $trace->record('find');
        $trace->record('findAll');

        $counts = $this->traceCounts();
        $this->assertCount(2, $counts);
        $this->assertSame([2, 1], array_values($counts));
        $this->assertStringStartsWith('find|', array_key_first($counts));
    }
}
