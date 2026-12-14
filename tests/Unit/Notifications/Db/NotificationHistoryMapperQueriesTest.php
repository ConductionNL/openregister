<?php

/**
 * NotificationHistoryMapperQueriesTest
 *
 * Direct tests of the NotificationHistoryMapper queries no test called:
 * countByStatus, countFiltered, markReadForSubject, archiveByObject and
 * findOwn, read off a recording query builder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Queries of {@see NotificationHistoryMapper}.
 */
class NotificationHistoryMapperQueriesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A mapper over a recording connection, with an empty log.
	 *
	 * @return NotificationHistoryMapper
	 */
	private function mapper(): NotificationHistoryMapper {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new NotificationHistoryMapper($db);
	}//end mapper()

	/**
	 * The recorded calls, one per line.
	 *
	 * @return string
	 */
	private function log(): string {
		return implode("\n", $this->queryLog);
	}//end log()

	/**
	 * Counts per status come back as integers, a row without a status is dropped, and without `since` nothing is filtered.
	 *
	 * @return void
	 */
	public function testCountByStatusGroupsAndCasts(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['status' => 'sent', 'status_count' => '3'], ['status' => 'failed', 'status_count' => 1], ['status' => '', 'status_count' => 9]]];

		$this->assertSame(['sent' => 3, 'failed' => 1], $mapper->countByStatus());
		$log = $this->log();
		$this->assertStringContainsString('selectAlias(COUNT(*), status_count)', $log);
		$this->assertStringContainsString('groupBy(status)', $log);
		$this->assertStringNotContainsString('dispatched_at', $log);
	}//end testCountByStatusGroupsAndCasts()

	/**
	 * With `since`, only notices dispatched at or after it are counted.
	 *
	 * @return void
	 */
	public function testCountByStatusSinceFiltersOnDispatch(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[]];

		$this->assertSame([], $mapper->countByStatus(new DateTime('2026-01-01')));
		$this->assertStringContainsString('where(gte(dispatched_at, :p1, NULL))', $this->log());
		$this->assertStringContainsString(':p1 = DateTime, datetime', $this->log());
	}//end testCountByStatusSinceFiltersOnDispatch()

	/**
	 * A filtered count applies the list's filters (archived and snoozed notices left out) and returns an integer.
	 *
	 * @return void
	 */
	public function testCountFilteredAppliesTheListFilters(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['count' => '4']]];

		$this->assertSame(4, $mapper->countFiltered(['status' => 'failed'], new DateTime('2026-06-01')));
		$log = $this->log();
		$this->assertStringContainsString('select(COUNT(*))', $log);
		$this->assertStringContainsString('andWhere(eq(status, :p1, NULL))', $log);
		$this->assertStringContainsString('andWhere(isNull(archived_at))', $log);
		$this->assertStringContainsString('lte(snoozed_until, :p2, NULL)', $log);
	}//end testCountFilteredAppliesTheListFilters()

	/**
	 * Marking read touches only the recipient's unread notices on the object, and one subject when given.
	 *
	 * @return void
	 */
	public function testMarkReadForSubjectIsScopedToRecipientObjectAndSubject(): void {
		$mapper = $this->mapper();

		$this->assertSame(1, $mapper->markReadForSubject('alice', 'obj-1', 'subj-1', new DateTime('2026-01-01')));
		$log = $this->log();
		$this->assertStringContainsString('set(read_at, :p1)', $log);
		$this->assertStringContainsString('where(eq(recipient, :p2, NULL))', $log);
		$this->assertStringContainsString(':p2 = alice', $log);
		$this->assertStringContainsString('andWhere(eq(object_uuid, :p3, NULL))', $log);
		$this->assertStringContainsString('andWhere(isNull(read_at))', $log);
		$this->assertStringContainsString('andWhere(eq(subject_id, :p4, NULL))', $log);
		$this->assertStringContainsString(':p4 = subj-1', $log);
		$this->assertStringContainsString('executeStatement()', $log);
	}//end testMarkReadForSubjectIsScopedToRecipientObjectAndSubject()

	/**
	 * Without a subject (null or empty) every unread notice on the object is marked.
	 *
	 * @return void
	 */
	public function testMarkReadForSubjectWithoutSubjectMarksTheWholeObject(): void {
		$mapper = $this->mapper();
		$mapper->markReadForSubject('alice', 'obj-1');
		$this->assertStringNotContainsString('subject_id', $this->log());

		$mapper = $this->mapper();
		$mapper->markReadForSubject('alice', 'obj-1', '');
		$this->assertStringNotContainsString('subject_id', $this->log());
		$this->assertStringContainsString('andWhere(isNull(read_at))', $this->log());
	}//end testMarkReadForSubjectWithoutSubjectMarksTheWholeObject()

	/**
	 * Archiving an object's notices sets archived_at only where it is not set yet.
	 *
	 * @return void
	 */
	public function testArchiveByObjectArchivesOnlyWhatIsNotArchived(): void {
		$mapper = $this->mapper();

		$this->assertSame(1, $mapper->archiveByObject('obj-1'));
		$log = $this->log();
		$this->assertStringContainsString('set(archived_at, :p1)', $log);
		$this->assertStringContainsString('where(eq(object_uuid, :p2, NULL))', $log);
		$this->assertStringContainsString('andWhere(isNull(archived_at))', $log);
		$this->assertStringNotContainsString('recipient', $log);
	}//end testArchiveByObjectArchivesOnlyWhatIsNotArchived()

	/**
	 * A notice is found by id and recipient together, at most one row.
	 *
	 * @return void
	 */
	public function testFindOwnMatchesIdAndRecipient(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['id' => 5, 'recipient' => 'alice']]];

		$this->assertSame(5, $mapper->findOwn(5, 'alice')?->getId());
		$log = $this->log();
		$this->assertStringContainsString('eq(id, :p1, NULL)', $log);
		$this->assertStringContainsString('eq(recipient, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = alice', $log);
		$this->assertStringContainsString('setMaxResults(1)', $log);
	}//end testFindOwnMatchesIdAndRecipient()

	/**
	 * A notice addressed to somebody else is not found: null, not an exception.
	 *
	 * @return void
	 */
	public function testFindOwnAnswersNullWhenNothingMatches(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[]];

		$this->assertNull($mapper->findOwn(5, 'bob'));
	}//end testFindOwnAnswersNullWhenNothingMatches()
}//end class
