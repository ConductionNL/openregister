<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of the SyncRecordMapper methods no test called: findPending
 * (scoped to source, execution and the pending status), findLatestBySource
 * (the newest record per external id, optionally of one status),
 * findOfSource (a record only within its own source), save (stamps updated
 * and writes) and objectUuidsTombstonedAt (distinct, non-empty uuids).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapper;
use OCA\OpenRegister\Db\SyncRecordTombstones;
use OCA\OpenRegister\Db\TombstoneMoment;
use OCA\OpenRegister\Service\Sync\SyncRecordStatusInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class SyncRecordMapperReadsTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function mapper(array ...$rowSets): SyncRecordMapper
    {
        $this->queryLog   = [];
        $this->queuedRows = $rowSets;
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return new SyncRecordMapper($db);
    }

    private function tombstones(array ...$rowSets): SyncRecordTombstones
    {
        $this->queryLog   = [];
        $this->queuedRows = $rowSets;
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return new SyncRecordTombstones($db);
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

    public function testFindPendingIsScopedToSourceExecutionAndStatus(): void
    {
        $mapper = $this->mapper([['id' => 5, 'external_id' => 'x', 'status' => SyncRecordStatusInterface::PENDING]]);

        $found = $mapper->findPending(3, 'exec-1');

        $this->assertCount(1, $found);
        $this->assertSame('x', $found[0]->getExternalId());
        $this->assertTrue($this->logged("= 3, 1"));
        $this->assertTrue($this->logged('= exec-1'));
        $this->assertTrue($this->logged('= ' . SyncRecordStatusInterface::PENDING . ','));
    }

    public function testFindLatestBySourceKeepsTheNewestPerExternalId(): void
    {
        $rows = [
            ['id' => 1, 'external_id' => 'a', 'status' => SyncRecordStatusInterface::PENDING],
            ['id' => 2, 'external_id' => 'a', 'status' => SyncRecordStatusInterface::FETCHED],
            ['id' => 3, 'external_id' => 'b', 'status' => SyncRecordStatusInterface::PENDING],
        ];

        $all = $this->mapper($rows)->findLatestBySource(7);
        $this->assertSame([2, 3], array_map(static fn (SyncRecord $r): int => $r->getId(), $all));
        $this->assertTrue($this->logged('isNotNull(external_id)'));

        $pending = $this->mapper($rows)->findLatestBySource(7, SyncRecordStatusInterface::PENDING);
        $this->assertSame([3], array_map(static fn (SyncRecord $r): int => $r->getId(), $pending));
    }

    public function testFindOfSourceAnswersNullOutsideTheSource(): void
    {
        $this->assertNull($this->mapper([])->findOfSource(7, 12));
        $this->assertTrue($this->logged('= 12, 1'));

        $found = $this->mapper([['id' => 12, 'source_id' => 7]])->findOfSource(7, 12);
        $this->assertSame(12, $found?->getId());
    }

    public function testSaveStampsUpdatedAndWrites(): void
    {
        $record = new SyncRecord();
        $record->setId(12);
        $record->setStatus(SyncRecordStatusInterface::PENDING);
        $record->resetUpdatedFields();

        $saved = $this->mapper()->save($record);

        $this->assertInstanceOf(DateTime::class, $saved->getUpdated());
        $this->assertTrue($this->logged('update(openregister_sync_records'));
        $this->assertTrue($this->logged('set(updated, :p1)'));
        $this->assertTrue($this->logged('executeStatement()'));
    }

    public function testObjectUuidsTombstonedAtSkipsEmptyUuids(): void
    {
        $tombstones = $this->tombstones([['object_uuid' => 'u-1'], ['object_uuid' => ''], ['object_uuid' => 'u-2']]);

        $this->assertSame(['u-1', 'u-2'], $tombstones->objectUuidsTombstonedAt(new TombstoneMoment(7, new DateTime('2026-12-06T10:00:00Z'))));
        $this->assertTrue($this->logged('selectDistinct(object_uuid)'));
        $this->assertTrue($this->logged('isNotNull(object_uuid)'));
    }
}
