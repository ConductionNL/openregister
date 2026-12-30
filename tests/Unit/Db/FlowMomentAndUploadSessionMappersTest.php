<?php

/**
 * FlowMomentMapper and UploadSessionMapper: the statements they build and what they answer.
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
use OCA\OpenRegister\Db\FlowMoment;
use OCA\OpenRegister\Db\FlowMomentKey;
use OCA\OpenRegister\Db\FlowMomentMapper;
use OCA\OpenRegister\Db\UploadSessionMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Neither mapper had a test that built it: the services that use them mock them.
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowMomentMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\UploadSessionMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowMoment::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowMomentKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\UploadSession::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowMomentAndUploadSessionMappersTest extends TestCase {
	use RecordsQueries;

	/**
	 * A moment with an id.
	 *
	 * @param int $id The row id.
	 *
	 * @return FlowMoment
	 */
	private function moment(int $id): FlowMoment {
		$moment = new FlowMoment();
		$moment->setId($id);

		return $moment;
	}//end moment()

	public function testFindMomentReadsOneRowForFlowNodeAndObject(): void {
		$this->results[] = [['id' => 5, 'flow_uuid' => 'f-1']];
		$this->results[] = [];
		$mapper = new FlowMomentMapper($this->recordingDb());

		$this->assertSame(5, $mapper->findMoment(new FlowMomentKey(flowUuid: 'f-1', nodeId: 'wait-1'), 'o-1')?->getId());
		$this->assertNull($mapper->findMoment(new FlowMomentKey(flowUuid: 'f-1', nodeId: 'wait-1'), 'o-2'), 'no row is no moment');

		$this->assertSame(
			'select(*) from(openregister_flow_moments) where(eq(flow_uuid, :p0)) andWhere(eq(node_id, :p1)) andWhere(eq(object_uuid, :p2)) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(['f-1', 'wait-1', 'o-1'], array_slice($this->boundValues(), 0, 3));
	}//end testFindMomentReadsOneRowForFlowNodeAndObject()

	public function testFindDueReadsUnfiredMomentsDueByNowOldestFirst(): void {
		$now = new DateTime('2026-12-06 12:00:00');
		(new FlowMomentMapper($this->recordingDb()))->findDue($now, 25);

		$this->assertSame(
			'select(*) from(openregister_flow_moments) where(isNull(fired_at)) andWhere(lte(due_at, :p0)) orderBy(due_at, ASC) setMaxResults(25) executeQuery()',
			$this->sql()
		);
		$this->assertSame([$now, IQueryBuilder::PARAM_DATETIME_MUTABLE], $this->params[':p0']);
	}//end testFindDueReadsUnfiredMomentsDueByNowOldestFirst()

	public function testClaimWinsOnlyWhenItChangedTheUnfiredRow(): void {
		$now = new DateTime('2026-12-06 12:00:00');
		$this->outcomes = [1, 0];
		$mapper = new FlowMomentMapper($this->recordingDb());

		$this->assertTrue($mapper->claimSkipped($this->moment(9), $now));
		$this->assertFalse($mapper->claim($this->moment(9), $now), 'another worker fired it first');

		$this->assertSame(
			'update(openregister_flow_moments) set(fired_at, :p0) set(skipped, :p1) where(eq(id, :p2)) andWhere(isNull(fired_at)) executeStatement()',
			$this->sql(0)
		);
		$this->assertSame([true, IQueryBuilder::PARAM_BOOL], $this->params[':p1']);
		$this->assertSame([9, IQueryBuilder::PARAM_INT], $this->params[':p2']);
		$this->assertSame([false, IQueryBuilder::PARAM_BOOL], $this->params[':p4'], 'not skipped by default');
	}//end testClaimWinsOnlyWhenItChangedTheUnfiredRow()

	public function testRecordRunAndDeleteForObject(): void {
		$this->affected = 3;
		$mapper = new FlowMomentMapper($this->recordingDb());

		$mapper->recordRun($this->moment(9), 'run-1');
		$this->assertSame(3, $mapper->deleteForObject('o-1'));

		$this->assertSame('update(openregister_flow_moments) set(run_uuid, :p0) where(eq(id, :p1)) executeStatement()', $this->sql(0));
		$this->assertSame('delete(openregister_flow_moments) where(eq(object_uuid, :p2)) executeStatement()', $this->sql(1));
		$this->assertSame(['run-1', 9, 'o-1'], $this->boundValues());
	}//end testRecordRunAndDeleteForObject()

	public function testFindByUploadIdAnswersTheSessionOrNull(): void {
		$this->results[] = [['id' => 3, 'upload_id' => 'up-1']];
		$this->results[] = [];
		$this->results[] = [['id' => 3], ['id' => 4]];
		$mapper = new UploadSessionMapper($this->recordingDb());

		$this->assertSame(3, $mapper->findByUploadId('up-1')?->getId());
		$this->assertNull($mapper->findByUploadId('up-2'), 'no session');
		$this->assertNull($mapper->findByUploadId('up-3'), 'two sessions for one upload id is no answer either');

		$this->assertSame('select(*) from(openregister_upload_sessions) where(eq(upload_id, :p0)) executeQuery()', $this->sql(0));
	}//end testFindByUploadIdAnswersTheSessionOrNull()

	public function testFindExpiredReadsSessionsPastTheirExpiryInIdOrder(): void {
		$now = new DateTime('2026-12-06');
		$mapper = new UploadSessionMapper($this->recordingDb());

		$mapper->findExpired($now);
		$mapper->findExpired($now, 10);

		$this->assertSame(
			'select(*) from(openregister_upload_sessions) where(lt(expires_at, :p0)) orderBy(id, ASC) setMaxResults(500) executeQuery()',
			$this->sql(0)
		);
		$this->assertStringContainsString('setMaxResults(10)', $this->sql(1));
		$this->assertSame([$now, IQueryBuilder::PARAM_DATE], $this->params[':p0']);
	}//end testFindExpiredReadsSessionsPastTheirExpiryInIdOrder()
}//end class
