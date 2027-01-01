<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of five mapper methods no test called: FlowMapper::findIdsOwnedBy
 * (nothing asked for a blank uid), SchemaRunEntryMapper::deleteByRun,
 * BulkJobMapper::findJobsOf (the caller's jobs, newest first, optionally one
 * state), ImportPreviewMapper::findUnprunedBefore (older, unpruned, never one
 * still previewing or committing, limit at least 1) and
 * ConfigurationValueMapper::findByKey.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\BulkJobMapper;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class SingleMapperReadsDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function db(array ...$rowSets): IDBConnection
    {
        $this->queryLog   = [];
        $this->queuedRows = $rowSets;
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return $db;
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

    public function testFindIdsOwnedBy(): void
    {
        $this->assertSame([], (new FlowMapper($this->db()))->findIdsOwnedBy('  '));
        $this->assertSame([], $this->queryLog);

        $mapper = new FlowMapper($this->db([['uuid' => 'f-1'], ['uuid' => 'f-2']]));
        $this->assertSame(['f-1', 'f-2'], $mapper->findIdsOwnedBy('jan'));
        $this->assertTrue($this->logged('eq(owner, :p1'));
        $this->assertTrue($this->logged('= jan'));
    }

    public function testDeleteByRun(): void
    {
        $this->assertSame(1, (new SchemaRunEntryMapper($this->db()))->deleteByRun(6));
        $this->assertTrue($this->logged('delete(openregister_schema_run_entries'));
        $this->assertTrue($this->logged('= 6, 1'));
    }

    public function testFindJobsOf(): void
    {
        $mapper = new BulkJobMapper($this->db([['id' => 2, 'started_by' => 'jan']]));

        $jobs = $mapper->findJobsOf('jan', new ListQuery(limit: 10, filters: ['state' => 'done']));

        $this->assertSame(2, $jobs[0]->getId());
        $this->assertTrue($this->logged('eq(started_by'));
        $this->assertTrue($this->logged('orderBy(id, DESC)'));
        $this->assertTrue($this->logged('= done'));

        (new BulkJobMapper($this->db([])))->findJobsOf('jan', new ListQuery());
        $this->assertFalse($this->logged('eq(state'));
    }

    public function testFindUnprunedBefore(): void
    {
        $mapper = new ImportPreviewMapper($this->db([]));

        $this->assertSame([], $mapper->findUnprunedBefore(new DateTime('2026-12-01'), 0));
        $this->assertTrue($this->logged('setMaxResults(1)'));
        $this->assertTrue($this->logged('isNull(rows_pruned_at)'));
        $this->assertTrue($this->logged('= ["previewing","committing"]'));
        $this->assertTrue($this->logged('orderBy(created, ASC)'));
    }

    public function testFindByKey(): void
    {
        $mapper = new ConfigurationValueMapper($this->db([['id' => 1, 'config_key' => 'a'], ['id' => 2, 'config_key' => 'a']]));

        $this->assertCount(2, $mapper->findByKey('a'));
        $this->assertTrue($this->logged('eq(config_key'));
        $this->assertTrue($this->logged('orderBy(id, ASC)'));
    }
}
