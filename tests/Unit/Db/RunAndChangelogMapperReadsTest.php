<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of JobRunMapper::findPage / ::countMatching and
 * SchemaChangelogMapper::findLatestBreakingSince / ::recordNotice, which no
 * test called: a page is newest first with the limit clamped to 1..MAX_LIMIT
 * and the offset to 0 or more, empty filter values add no condition, the
 * count reads the `total` column (0 without a row); the newest breaking entry
 * since a moment, null when there is none; a notice records the recipient
 * count and a send time.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\JobRunFilter;
use OCA\OpenRegister\Db\JobRunMapper;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class RunAndChangelogMapperReadsTest extends TestCase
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

    public function testFindPageClampsAndSkipsEmptyFilters(): void
    {
        $mapper = new JobRunMapper($this->db([['id' => 8, 'job_class' => 'A']]));

        $runs = $mapper->findPage(new JobRunFilter(jobClass: 'A', outcome: ''), new ListQuery(limit: 9999, offset: -4));

        $this->assertSame(8, $runs[0]->getId());
        $this->assertTrue($this->logged('setMaxResults(' . JobRunMapper::MAX_LIMIT . ')'));
        $this->assertTrue($this->logged('setFirstResult(0)'));
        $this->assertTrue($this->logged('orderBy(started, DESC)'));
        $this->assertTrue($this->logged('eq(job_class'));
        $this->assertFalse($this->logged('eq(outcome'));
        $this->assertFalse($this->logged('gte(started'));

        $mapper = new JobRunMapper($this->db([]));
        $mapper->findPage(new JobRunFilter(until: new DateTime('2026-12-06')), new ListQuery(limit: 0));
        $this->assertTrue($this->logged('setMaxResults(1)'));
        $this->assertTrue($this->logged('lte(started'));
    }

    public function testCountMatchingReadsTheTotal(): void
    {
        $this->assertSame(42, (new JobRunMapper($this->db([['total' => '42']])))->countMatching(new JobRunFilter(outcome: 'failed')));
        $this->assertTrue($this->logged('eq(outcome'));

        $this->assertSame(0, (new JobRunMapper($this->db([])))->countMatching(new JobRunFilter()));
    }

    public function testFindLatestBreakingSince(): void
    {
        $mapper = new SchemaChangelogMapper($this->db([]));
        $this->assertNull($mapper->findLatestBreakingSince(5, new DateTime('2026-12-01')));
        $this->assertTrue($this->logged('= breaking'));
        $this->assertTrue($this->logged('setMaxResults(1)'));
        $this->assertTrue($this->logged('orderBy(id, DESC)'));

        $mapper = new SchemaChangelogMapper($this->db([['id' => 3, 'schema_id' => 5, 'classification' => 'breaking']]));
        $this->assertSame(3, $mapper->findLatestBreakingSince(5, new DateTime('2026-12-01'))?->getId());
    }

    public function testRecordNoticeStoresCountAndTime(): void
    {
        $entry = new SchemaChangelog();
        $entry->setId(3);
        $entry->resetUpdatedFields();

        $saved = (new SchemaChangelogMapper($this->db()))->recordNotice($entry, 17);

        $this->assertSame(17, $saved->getNoticeSentTo());
        $this->assertInstanceOf(DateTime::class, $saved->getNoticeSentAt());
        $this->assertTrue($this->logged('set(notice_sent_to'));
        $this->assertTrue($this->logged('executeStatement()'));
    }
}
