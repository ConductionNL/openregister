<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the two quality-audit mappers no test named: what each
 * query reads and in which order, that a new audit or run gets a v4 uuid
 * (and an audit its created/updated stamps) while an existing one is
 * updated untouched, that failures are written one row per record with
 * their rules as a JSON list and read back as entities, and that deleting
 * an audit's runs removes their failures first and only when there are runs.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditFailure;
use OCA\OpenRegister\Db\QualityAuditMapper;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Db\QualityAuditRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class QualityAuditMappersTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    private function db(): IDBConnection
    {
        $this->queryLog       = [];
        $this->builderCount   = 0;
        $this->parameterCount = 0;
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return $db;
    }

    private function log(): string
    {
        return implode("\n", $this->queryLog);
    }

    public function testAuditPagesByNameThenIdAndScheduledReadsOnlyScheduledAudits(): void
    {
        $mapper = new QualityAuditMapper($this->db());
        $mapper->findPage(new ListQuery(10, 20));
        $log = $this->log();
        self::assertStringContainsString('#1 from(openregister_quality_audits', $log);
        self::assertStringContainsString("#1 orderBy(name, ASC)\n#1 addOrderBy(id, ASC)", $log);
        self::assertStringContainsString('#1 setMaxResults(10)', $log);
        self::assertStringContainsString('#1 setFirstResult(20)', $log);

        $mapper = new QualityAuditMapper($this->db());
        $mapper->findScheduled();
        self::assertStringContainsString('expr.isNotNull(schedule)', $this->log());
        self::assertStringContainsString('#1 orderBy(id, ASC)', $this->log());
    }

    public function testFindReadsOneAuditById(): void
    {
        $this->queuedRows = [[['id' => 3, 'name' => 'Volledigheid']]];
        $audit = (new QualityAuditMapper($this->db()))->find(3);
        self::assertSame('Volledigheid', $audit->getName());
        self::assertStringContainsString('param :p1 = 3, 1', $this->log());
    }

    public function testANewAuditGetsAUuidAndBothStampsAndIsInserted(): void
    {
        $audit = (new QualityAuditMapper($this->db()))->persist(new QualityAudit());
        self::assertMatchesRegularExpression(self::UUID_V4, (string) $audit->getUuid());
        self::assertNotNull($audit->getCreated());
        self::assertSame($audit->getCreated(), $audit->getUpdated());
        self::assertStringContainsString('#1 insert(openregister_quality_audits)', $this->log());
    }

    public function testANewAuditKeepsAUuidItAlreadyHas(): void
    {
        $audit = new QualityAudit();
        $audit->setUuid('kept-uuid');
        self::assertSame('kept-uuid', (new QualityAuditMapper($this->db()))->persist($audit)->getUuid());
    }

    public function testAnExistingAuditIsUpdatedWithOnlyItsUpdatedStampChanged(): void
    {
        $audit = new QualityAudit();
        $audit->setId(7);
        $audit->resetUpdatedFields();
        $saved = (new QualityAuditMapper($this->db()))->persist($audit);
        self::assertNull($saved->getUuid());
        self::assertNull($saved->getCreated());
        self::assertNotNull($saved->getUpdated());
        self::assertStringContainsString('#1 update(openregister_quality_audits, NULL)', $this->log());
        self::assertSame(1, substr_count($this->log(), ' set('));
        self::assertStringContainsString('#1 set(updated, :p1)', $this->log());
        self::assertStringNotContainsString('insert(', $this->log());
    }

    public function testRunsOfAnAuditAreReadOldestFirst(): void
    {
        (new QualityAuditRunMapper($this->db()))->findByAudit(4, new ListQuery(5));
        $log = $this->log();
        self::assertStringContainsString('#1 from(openregister_quality_audit_runs', $log);
        self::assertStringContainsString('expr.eq(audit_id, :p1', $log);
        self::assertStringContainsString("#1 orderBy(started_at, ASC)\n#1 addOrderBy(id, ASC)", $log);
    }

    public function testANewRunGetsAUuidAndAnExistingRunIsUpdated(): void
    {
        $mapper = new QualityAuditRunMapper($this->db());
        $run    = $mapper->persist(new QualityAuditRun());
        self::assertMatchesRegularExpression(self::UUID_V4, (string) $run->getUuid());
        self::assertStringContainsString('#1 insert(openregister_quality_audit_runs)', $this->log());

        $existing = new QualityAuditRun();
        $existing->setId(9);
        $existing->resetUpdatedFields();
        $existing->setVerdict('pass');
        $mapper = new QualityAuditRunMapper($this->db());
        self::assertNull($mapper->persist($existing)->getUuid());
        self::assertStringContainsString('#1 update(openregister_quality_audit_runs, NULL)', $this->log());
        self::assertStringNotContainsString('insert(', $this->log());
    }

    public function testFailuresAreWrittenOneRowPerRecordWithTheirRulesAsAList(): void
    {
        (new QualityAuditRunMapper($this->db()))->addFailures(
            5,
            [
                ['record' => 'r1', 'rules' => ['title' => 'required']],
                ['record' => 'r2', 'rules' => ['a', 'b']],
            ]
        );
        $log = $this->log();
        self::assertSame(2, substr_count($log, 'insert(openregister_quality_audit_failures)'));
        self::assertSame(2, substr_count($log, 'executeStatement()'));
        self::assertStringContainsString('param :p3 = ["required"], 2', $log);
        self::assertStringContainsString('param :p6 = ["a","b"], 2', $log);
    }

    public function testNoFailuresWritesNothing(): void
    {
        (new QualityAuditRunMapper($this->db()))->addFailures(5, []);
        self::assertSame('', $this->log());
    }

    public function testFailuresAreReadBackAsEntitiesInIdOrder(): void
    {
        $this->queuedRows = [[
            ['id' => 1, 'run_id' => 5, 'record' => 'r1', 'rules' => '["required"]'],
            ['id' => 2, 'run_id' => 5, 'record' => 'r2', 'rules' => '["a"]'],
        ]];
        $failures = (new QualityAuditRunMapper($this->db()))->findFailures(5, new ListQuery(10));
        self::assertCount(2, $failures);
        self::assertContainsOnlyInstancesOf(QualityAuditFailure::class, $failures);
        self::assertSame('r2', $failures[1]->getRecord());
        self::assertStringContainsString('#1 orderBy(id, ASC)', $this->log());
    }

    public function testDeletingAnAuditsRunsRemovesTheirFailuresFirst(): void
    {
        $this->queuedRows = [[['id' => 11], ['id' => 12]]];
        (new QualityAuditRunMapper($this->db()))->deleteByAudit(4);
        $log = $this->log();
        self::assertStringContainsString('#2 delete(openregister_quality_audit_failures, NULL)', $log);
        self::assertStringContainsString('= [11,12], 101', $log);
        self::assertStringContainsString('#3 delete(openregister_quality_audit_runs, NULL)', $log);
    }

    public function testDeletingAnAuditWithoutRunsTouchesNoFailures(): void
    {
        (new QualityAuditRunMapper($this->db()))->deleteByAudit(4);
        $log = $this->log();
        self::assertStringNotContainsString('openregister_quality_audit_failures', $log);
        self::assertStringContainsString('#2 delete(openregister_quality_audit_runs, NULL)', $log);
    }
}
