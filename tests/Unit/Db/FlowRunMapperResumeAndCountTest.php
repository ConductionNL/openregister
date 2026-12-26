<?php

/**
 * FlowRunMapper: runs due to resume, awaiting consent or by correlation key, the run count and the heartbeat.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * findByUuid(), findDue(), findAwaitingConsent(), findSuspendedByCorrelationKey(), countRunsForFlow(), touch(), writeSubjects() and findUnseededSubjectRuns().
 *
 * @covers \OCA\OpenRegister\Db\FlowRunMapper
 * @uses \OCA\OpenRegister\Db\FlowRun\FlowRunMapperSupport
 * @uses   \OCA\OpenRegister\Db\FlowRun
 */
final class FlowRunMapperResumeAndCountTest extends TestCase {
	use RecordsQueries;

	public function testARunByUuidOrMissing(): void {
		$this->results = [[['id' => 2]], []];
		$mapper = new FlowRunMapper($this->recordingDb());

		$this->assertSame(2, $mapper->findByUuid('run-1')->getId());
		$this->assertSame('select(*) from(openregister_flow_runs) where(eq(uuid, :p0)) executeQuery()', $this->sql(0));

		$this->expectException(DoesNotExistException::class);
		$mapper->findByUuid('run-2');
	}//end testARunByUuidOrMissing()

	public function testSuspendedRunsAreDueOnceTheirResumeTimeHasComeEarliestFirst(): void {
		$now = new DateTime('2026-12-06 12:00:00');
		$mapper = new FlowRunMapper($this->recordingDb());
		$mapper->findDue($now);
		$mapper->findDue($now, 5);

		$this->assertSame(
			'select(*) from(openregister_flow_runs) where(eq(status, :p0)) andWhere(isNotNull(resume_at)) andWhere(lte(resume_at, :p1)) orderBy(resume_at, ASC) setMaxResults(25) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(FlowRun::STATUS_SUSPENDED, $this->bound(':p0'));
		$this->assertSame([$now, IQueryBuilder::PARAM_DATETIME_MUTABLE], $this->params[':p1']);
		$this->assertStringContainsString('setMaxResults(5)', $this->sql(1));
	}//end testSuspendedRunsAreDueOnceTheirResumeTimeHasComeEarliestFirst()

	public function testRunsAwaitingConsentOldestFirst(): void {
		(new FlowRunMapper($this->recordingDb()))->findAwaitingConsent();

		$this->assertSame('select(*) from(openregister_flow_runs) where(eq(status, :p0)) orderBy(id, ASC) setMaxResults(25) executeQuery()', $this->sql());
		$this->assertSame(FlowRun::STATUS_AWAITING_CONSENT, $this->bound(':p0'));
	}//end testRunsAwaitingConsentOldestFirst()

	public function testACorrelationKeyFindsAtMostTwoSuspendedRunsSoAnAmbiguityShows(): void {
		(new FlowRunMapper($this->recordingDb()))->findSuspendedByCorrelationKey('case-7');

		$this->assertSame(
			'select(*) from(openregister_flow_runs) where(eq(status, :p0)) andWhere(eq(correlation_key, :p1)) orderBy(id, ASC) setMaxResults(2) executeQuery()',
			$this->sql()
		);
		$this->assertSame([FlowRun::STATUS_SUSPENDED, 'case-7'], $this->boundValues());
	}//end testACorrelationKeyFindsAtMostTwoSuspendedRunsSoAnAmbiguityShows()

	public function testRunsOfAFlowAreCountedAndABlankFlowHasNone(): void {
		$this->results = [[['total' => '6']], []];
		$mapper = new FlowRunMapper($this->recordingDb());

		$this->assertSame(6, $mapper->countRunsForFlow('flow-1'));
		$this->assertSame(0, $mapper->countRunsForFlow('flow-2'), 'no row counts 0');
		$this->assertSame(0, $mapper->countRunsForFlow('  '));
		$this->assertCount(2, $this->queries, 'a blank flow id asks nothing');
		$this->assertSame('select(COUNT(*) AS `total`) from(openregister_flow_runs) where(eq(flow_id, :p0)) executeQuery()', $this->sql(0));
	}//end testRunsOfAFlowAreCountedAndABlankFlowHasNone()

	public function testTheHeartbeatTouchesOnlyARunningRun(): void {
		$this->outcomes = [1, 0];
		$when = new DateTime('2026-12-06 12:00:00');
		$mapper = new FlowRunMapper($this->recordingDb());

		$this->assertTrue($mapper->touch('run-1', $when));
		$this->assertFalse($mapper->touch('run-1', $when), 'no longer running');
		$this->assertFalse($mapper->touch('', $when));
		$this->assertCount(2, $this->queries, 'an empty uuid asks nothing');
		$this->assertSame(
			'update(openregister_flow_runs) set(updated, :p0) where(eq(uuid, :p1)) andWhere(eq(status, :p2)) executeStatement()',
			$this->sql(0)
		);
		$this->assertSame(FlowRun::STATUS_RUNNING, $this->bound(':p2'));
	}//end testTheHeartbeatTouchesOnlyARunningRun()
	/**
	 * writeSubjects() writes the `subjects` column alone, by id, as JSON; a repair seeding a subject touches nothing else.
	 *
	 * @spec openspec/specs/flow-run-subjects/spec.md
	 */
	public function testWriteSubjectsWritesOnlyTheSubjectsColumnById(): void {
		$this->outcomes = [1, 0];
		$mapper = new FlowRunMapper($this->recordingDb());

		$run = FlowRun::fromRow(['id' => 7, 'uuid' => 'run-7', 'subjects' => null]);
		$run->setSubjects(['trigger' => ['uuid' => 'obj-7']]);
		$this->assertTrue($mapper->writeSubjects($run));
		$this->assertSame(
			'update(openregister_flow_runs) set(subjects, :p0) where(eq(id, :p1)) executeStatement()',
			$this->sql(0)
		);
		$this->assertSame('{"trigger":{"uuid":"obj-7"}}', $this->bound(':p0'));
		$this->assertSame([7, IQueryBuilder::PARAM_INT], $this->params[':p1']);

		$this->assertFalse($mapper->writeSubjects(FlowRun::fromRow(['id' => 8, 'subjects' => null])), 'no row updated');
	}//end testWriteSubjectsWritesOnlyTheSubjectsColumnById()

	/**
	 * findUnseededSubjectRuns() filters in SQL on no subjects and a subject uuid, and pages by id, ascending.
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 */
	public function testUnseededRunsAreFilteredInSqlAndPagedById(): void {
		$this->results = [[['id' => 41, 'uuid' => 'run-41', 'subject_uuid' => 'obj-41']]];
		$mapper = new FlowRunMapper($this->recordingDb());

		$runs = $mapper->findUnseededSubjectRuns(40, 500, ['id', 'uuid', 'subject_uuid']);

		$this->assertCount(1, $runs);
		$this->assertSame(41, $runs[0]->getId());
		$sql = $this->sql(0);
		$this->assertStringContainsString('select(id, uuid, subject_uuid)', $sql);
		$this->assertStringContainsString('where(isNull(subjects))', $sql);
		$this->assertStringContainsString('andWhere(isNotNull(subject_uuid))', $sql);
		$this->assertStringContainsString('orderBy(id, ASC)', $sql);
		$this->assertStringContainsString('setMaxResults(500)', $sql);
		$this->assertStringNotContainsString('setFirstResult', $sql, 'keyset, never an offset');
		$this->assertContains([40, IQueryBuilder::PARAM_INT], $this->params);
	}//end testUnseededRunsAreFilteredInSqlAndPagedById()
}//end class
