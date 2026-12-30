<?php

/**
 * The flow timer mapper against the table the app's migrations create.
 *
 * FlowTimerMapperQueriesTest pins the predicates on a fluent query-builder
 * harness, which accepts any column and any combination. These tests run the
 * same readers as SQL on the migrated `openregister_flow_timers` table: due
 * expiries and rungs (armed only, inclusive of now, oldest first, capped), a
 * subject's timers by state, a run's open timers through either link, paging
 * by state, the one-shot fired claim, and the open timers of a calendar.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\TimerSubject;
use OCA\OpenRegister\Db\FlowTimerMapper;
use OCA\OpenRegister\Db\IdCursor;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowTimerMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowTimer\TimerSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdCursor::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowTimerMapperMigratedTest extends TestCase {

	private const NOW = '2026-12-07 09:00:00';

	private FlowTimerMapper $mapper;

	/**
	 * Timer ids by uuid, as stored.
	 *
	 * @var array<string, int>
	 */
	private array $ids = [];

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_flow_timers']);
		$this->mapper = new FlowTimerMapper(db: $database->idbConnection());

		// [uuid, state, purpose, fireAt, nextRungAt, subjectType, subjectUuid, runUuid, calendarSlug].
		$rows = [
			['t-1', FlowTimer::STATE_ARMED, FlowTimer::PURPOSE_EXPIRY, '2026-12-07 08:00:00', null, 'task', 'task-1', 'run-1', 'nl'],
			['t-2', FlowTimer::STATE_ARMED, FlowTimer::PURPOSE_EXPIRY, self::NOW, '2026-12-07 07:00:00', 'task', 'task-1', null, 'nl'],
			['t-3', FlowTimer::STATE_ARMED, FlowTimer::PURPOSE_EXPIRY, '2026-12-07 09:00:01', '2026-12-07 06:00:00', 'object', 'obj-1', null, 'be'],
			['t-4', FlowTimer::STATE_ARMED, FlowTimer::PURPOSE_DUE, '2026-12-06 09:00:00', null, 'run', 'run-1', null, 'nl'],
			['t-5', FlowTimer::STATE_SUSPENDED, FlowTimer::PURPOSE_EXPIRY, '2026-12-01 09:00:00', '2026-12-01 09:00:00', 'task', 'task-1', 'run-1', 'nl'],
			['t-6', FlowTimer::STATE_FIRED, FlowTimer::PURPOSE_EXPIRY, '2026-12-01 09:00:00', null, 'run', 'run-1', 'run-1', 'nl'],
			['t-7', FlowTimer::STATE_ARMED, FlowTimer::PURPOSE_EXPIRY, '2026-12-05 09:00:00', null, 'task', 'task-2', 'run-2', null],
		];
		foreach ($rows as [$uuid, $state, $purpose, $fireAt, $nextRungAt, $subjectType, $subjectUuid, $runUuid, $calendar]) {
			$timer = new FlowTimer();
			$timer->setUuid($uuid);
			$timer->setState($state);
			$timer->setPurpose($purpose);
			$timer->setLegalEffect(FlowTimer::LEGAL_NONE);
			$timer->setFireAt(new DateTime($fireAt));
			$timer->setNextRungAt($nextRungAt === null ? null : new DateTime($nextRungAt));
			$timer->setSubjectType($subjectType);
			$timer->setSubjectUuid($subjectUuid);
			$timer->setRunUuid($runUuid);
			$timer->setCalendarSlug($calendar);
			$timer->setAnchorAt(new DateTime('2026-11-01 09:00:00'));
			$timer->setBudgetValue(10.0);
			$timer->setBudgetUnit('days');
			$this->ids[$uuid] = (int) $this->mapper->insert($timer)->getId();
		}
	}//end setUp()

	/**
	 * The uuids of the given timers, in the order they came back.
	 *
	 * @param FlowTimer[] $timers The timers.
	 *
	 * @return string[]
	 */
	private static function uuids(array $timers): array {
		return array_map(static fn (FlowTimer $timer): string => (string) $timer->getUuid(), $timers);
	}//end uuids()

	/**
	 * Due expiries are armed expiry timers at or before now, oldest first, capped.
	 *
	 * @return void
	 */
	public function testFindDueExpiries(): void {
		$now = new DateTime(self::NOW);

		$this->assertSame(['t-7', 't-1', 't-2'], self::uuids($this->mapper->findDueExpiries(now: $now, limit: 10)));
		$this->assertSame(['t-7'], self::uuids($this->mapper->findDueExpiries(now: $now, limit: 1)));
	}//end testFindDueExpiries()

	/**
	 * Due rungs are armed timers whose next rung is at or before now, oldest first, capped.
	 *
	 * @return void
	 */
	public function testFindDueRungs(): void {
		$this->assertSame(['t-3', 't-2'], self::uuids($this->mapper->findDueRungs(now: new DateTime(self::NOW), limit: 10)));
		$this->assertSame(['t-3'], self::uuids($this->mapper->findDueRungs(now: new DateTime('2026-12-07 06:00:00'), limit: 10)));
		$this->assertSame(['t-3'], self::uuids($this->mapper->findDueRungs(now: new DateTime(self::NOW), limit: 1)));
	}//end testFindDueRungs()

	/**
	 * A subject's timers in id order, narrowed by state when asked.
	 *
	 * @return void
	 */
	public function testFindBySubject(): void {
		$subject = new TimerSubject(type: 'task', uuid: 'task-1');

		$this->assertSame(['t-1', 't-2', 't-5'], self::uuids($this->mapper->findBySubject(subject: $subject)));
		$this->assertSame(['t-5'], self::uuids($this->mapper->findBySubject(subject: $subject, states: [FlowTimer::STATE_SUSPENDED])));
		$this->assertSame([], $this->mapper->findBySubject(subject: new TimerSubject(type: 'object', uuid: 'task-1')));
	}//end testFindBySubject()

	/**
	 * A run's open timers: linked by run uuid or with the run as subject, never terminal ones.
	 *
	 * @return void
	 */
	public function testFindOpenByRun(): void {
		$this->assertSame(['t-1', 't-4', 't-5'], self::uuids($this->mapper->findOpenByRun(runUuid: 'run-1')));
		$this->assertSame(['t-7'], self::uuids($this->mapper->findOpenByRun(runUuid: 'run-2')));
	}//end testFindOpenByRun()

	/**
	 * Timers of one state after an id cursor, capped.
	 *
	 * @return void
	 */
	public function testFindByStatePaged(): void {
		$this->assertSame(
			['t-2', 't-3'],
			self::uuids($this->mapper->findByStatePaged(state: FlowTimer::STATE_ARMED, cursor: new IdCursor(afterId: $this->ids['t-1'], limit: 2)))
		);
		$this->assertSame(
			['t-6'],
			self::uuids($this->mapper->findByStatePaged(state: FlowTimer::STATE_FIRED, cursor: new IdCursor(afterId: 0, limit: 10)))
		);
	}//end testFindByStatePaged()

	/**
	 * Only an armed timer can be claimed as fired, and only once.
	 *
	 * @return void
	 */
	public function testClaimFiredOnce(): void {
		$firedAt = new DateTime(self::NOW);

		$this->assertTrue($this->mapper->claimFired(uuid: 't-1', firedAt: $firedAt));
		$this->assertFalse($this->mapper->claimFired(uuid: 't-1', firedAt: $firedAt));
		$this->assertFalse($this->mapper->claimFired(uuid: 't-5', firedAt: $firedAt));

		$claimed = $this->mapper->findByUuid(uuid: 't-1');
		$this->assertSame(FlowTimer::STATE_FIRED, $claimed->getState());
		$this->assertSame(self::NOW, $claimed->getFiredAt()?->format('Y-m-d H:i:s'));
		$this->assertSame(FlowTimer::STATE_SUSPENDED, $this->mapper->findByUuid(uuid: 't-5')->getState());
	}//end testClaimFiredOnce()

	/**
	 * The open timers of a calendar in id order, capped, and their count.
	 *
	 * @return void
	 */
	public function testOpenByCalendarSlug(): void {
		$this->assertSame(['t-1', 't-2', 't-4', 't-5'], self::uuids($this->mapper->findOpenByCalendarSlug(calendarSlug: 'nl', limit: 10)));
		$this->assertSame(['t-1', 't-2'], self::uuids($this->mapper->findOpenByCalendarSlug(calendarSlug: 'nl', limit: 2)));
		$this->assertSame(4, $this->mapper->countOpenByCalendarSlug(calendarSlug: 'nl'));
		$this->assertSame(1, $this->mapper->countOpenByCalendarSlug(calendarSlug: 'be'));
		$this->assertSame(0, $this->mapper->countOpenByCalendarSlug(calendarSlug: 'none'));
	}//end testOpenByCalendarSlug()

	/**
	 * Insert stamps a creation time; update stamps an update time.
	 *
	 * @return void
	 */
	public function testInsertAndUpdateStampTimes(): void {
		$timer = $this->mapper->findByUuid(uuid: 't-3');
		$this->assertNotNull($timer->getCreated());

		$timer->setTitle('Renamed');
		$this->mapper->update($timer);

		$read = $this->mapper->findByUuid(uuid: 't-3');
		$this->assertSame('Renamed', $read->getTitle());
		$this->assertNotNull($read->getUpdated());
	}//end testInsertAndUpdateStampTimes()
}//end class
