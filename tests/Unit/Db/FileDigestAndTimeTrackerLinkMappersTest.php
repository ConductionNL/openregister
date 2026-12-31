<?php

/**
 * FileDigestMapper and TimeTrackerLinkMapper: the reads and writes no test ran.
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
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\TimeTrackerLinkMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * FileDigestMapper findOpenAfter/flagMismatch/findOpenForFile; TimeTrackerLinkMapper deleteByObjectAndEntryId/findAll.
 */
#[CoversClass(\OCA\OpenRegister\Db\FileDigestMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TimeTrackerLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
final class FileDigestAndTimeTrackerLinkMappersTest extends TestCase {
	use RecordsQueries;

	public function testOpenDigestsAreReadAfterAnIdInIdOrder(): void {
		(new FileDigestMapper($this->recordingDb()))->findOpenAfter(40, 25);

		$this->assertSame(
			'select(*) from(openregister_file_digests) where(isNull(unpublished_at)) andWhere(gt(id, :p0)) orderBy(id, ASC) setMaxResults(25) executeQuery()',
			$this->sql()
		);
		$this->assertSame([40, IQueryBuilder::PARAM_INT], $this->params[':p0']);
	}//end testOpenDigestsAreReadAfterAnIdInIdOrder()

	public function testAMismatchIsFlaggedOnceWithTheDigestFound(): void {
		$this->outcomes = [1, 0];
		$moment = new DateTime('2026-12-06 12:00:00');
		$mapper = new FileDigestMapper($this->recordingDb());

		$found = new FileDigest();
		$found->setId(8);
		$found->setMismatchAt($moment);
		$found->setMismatchSha256('abc');

		$this->assertSame(1, $mapper->flagMismatch($found));
		$this->assertSame(0, $mapper->flagMismatch($found), 'already flagged');

		$this->assertSame(
			'update(openregister_file_digests) set(mismatch_at, :p0) set(mismatch_sha256, :p1) where(eq(id, :p2)) andWhere(isNull(mismatch_at)) executeStatement()',
			$this->sql(0)
		);
		$this->assertSame([$moment, IQueryBuilder::PARAM_DATETIME_MUTABLE], $this->params[':p0']);
		$this->assertSame(['abc', IQueryBuilder::PARAM_STR], $this->params[':p1']);
	}//end testAMismatchIsFlaggedOnceWithTheDigestFound()

	public function testAFilesOpenDigestIsItsNewestUnpublishedOne(): void {
		$this->results[] = [['id' => 12], ['id' => 3]];
		$this->results[] = [];
		$mapper = new FileDigestMapper($this->recordingDb());

		$this->assertSame(12, $mapper->findOpenForFile(301)?->getId());
		$this->assertNull($mapper->findOpenForFile(302));
		$this->assertSame(
			'select(*) from(openregister_file_digests) where(eq(file_id, :p0)) andWhere(isNull(unpublished_at)) orderBy(id, DESC) setMaxResults(1) executeQuery()',
			$this->sql(0)
		);
	}//end testAFilesOpenDigestIsItsNewestUnpublishedOne()

	public function testALinkIsDeletedByObjectAndAnEntryIdOfAnyKind(): void {
		$this->affected = 2;

		$this->assertSame(2, (new TimeTrackerLinkMapper($this->recordingDb()))->deleteByObjectAndEntryId('o-1', 'entry-9'));
		$this->assertSame(
			'delete(openregister_timetracker_links) where(eq(object_uuid, :p1)) andWhere(orX(eq(client_id, :p0), eq(task_id, :p0), eq(time_id, :p0))) executeStatement()',
			$this->sql()
		);
		$this->assertSame(['entry-9', 'o-1'], $this->boundValues());
	}//end testALinkIsDeletedByObjectAndAnEntryIdOfAnyKind()

	public function testAllLinksOrThoseOfOneObjectInIdOrder(): void {
		$mapper = new TimeTrackerLinkMapper($this->recordingDb());
		$mapper->findAll();
		$mapper->findAll('o-1');

		$this->assertSame('select(*) from(openregister_timetracker_links) orderBy(id, ASC) executeQuery()', $this->sql(0));
		$this->assertSame('select(*) from(openregister_timetracker_links) orderBy(id, ASC) where(eq(object_uuid, :p0)) executeQuery()', $this->sql(1));
	}//end testAllLinksOrThoseOfOneObjectInIdOrder()
}//end class
