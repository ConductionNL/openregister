<?php

/**
 * The object read-state and calendar link mappers against their migrated tables.
 *
 * Their goldens pin the query shape on a mocked query builder, and the services
 * that use them mock them. These tests run them as SQL on the migrated
 * `openregister_object_read_state` and `openregister_calendar_links` tables:
 * marking an object seen once per user (a second sighting refreshes the row,
 * its scope and its sub-items), the seen set narrowed by register and schema,
 * unread among a list, mark unread, invalidating other readers; and an
 * object's calendar links by start, by event and calendar, and the delete.
 *
 * It needs a Nextcloud server's classes for the migrated tables, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Db\CalendarLinkMapper;
use OCA\OpenRegister\Db\ObjectReadState;
use OCA\OpenRegister\Db\ObjectReadStateMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectReadStateMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CalendarLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectReadState::class)]
#[UsesClass(\OCA\OpenRegister\Db\CalendarLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectReadState\ReadStateScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ReadStateAndCalendarLinkMappersMigratedTest extends TestCase {

	private ObjectReadStateMapper $readStates;

	private CalendarLinkMapper $calendarLinks;

	protected function setUp(): void {
		$database            = new MigratedSqliteDatabase($this, [ObjectReadStateMapper::TABLE, 'openregister_calendar_links']);
		$this->readStates    = new ObjectReadStateMapper(db: $database->idbConnection());
		$this->calendarLinks = new CalendarLinkMapper(db: $database->idbConnection());
	}//end setUp()

	/**
	 * A sighting of one object by one user.
	 *
	 * @param string        $user     The user.
	 * @param string        $object   The object uuid.
	 * @param string|null   $register The register, or null.
	 * @param string|null   $schema   The schema, or null.
	 * @param array|null    $subSeen  The sub-items seen, or null.
	 * @param DateTime|null $at       When, or null for now.
	 *
	 * @return ObjectReadState
	 */
	private function seen(string $user, string $object, ?string $register=null, ?string $schema=null, ?array $subSeen=null, ?DateTime $at=null): ObjectReadState {
		$sighting = new ObjectReadState();
		$sighting->setUserId($user);
		$sighting->setObjectUuid($object);
		$sighting->setRegister($register);
		$sighting->setSchema($schema);
		$sighting->setSubSeen($subSeen);
		$sighting->setLastSeenAt($at);

		return $this->readStates->markSeen(sighting: $sighting);
	}//end seen()

	/**
	 * A second sighting refreshes the one row: time, a given scope, and merged sub-items.
	 *
	 * @return void
	 */
	public function testMarkSeenKeepsOneRowPerUserAndObject(): void {
		$first = $this->seen(user: 'ines', object: 'obj-a', register: 'r1', schema: 's1', at: new DateTime('2026-12-01 09:00:00'));
		$this->assertSame([], $first->getSubSeen());
		$this->assertSame('2026-12-01', $first->getCreated()?->format('Y-m-d'));

		$this->seen(user: 'ines', object: 'obj-a', register: '', schema: 's2', subSeen: ['note-1' => true], at: new DateTime('2026-12-02 09:00:00'));
		$this->seen(user: 'ines', object: 'obj-a', subSeen: ['note-2' => true], at: new DateTime('2026-12-03 09:00:00'));
		$this->seen(user: 'ines', object: 'obj-a', at: new DateTime('2026-12-04 09:00:00'));

		$row = $this->readStates->findOne(userId: 'ines', objectUuid: 'obj-a');
		$this->assertSame($first->getId(), $row?->getId());
		$this->assertSame('r1', $row->getRegister());
		$this->assertSame('s2', $row->getSchema());
		$this->assertSame(['note-1' => true, 'note-2' => true], $row->getSubSeen());
		$this->assertSame('2026-12-04', $row->getLastSeenAt()?->format('Y-m-d'));
		$this->assertNull($this->readStates->findOne(userId: 'karel', objectUuid: 'obj-a'));
	}//end testMarkSeenKeepsOneRowPerUserAndObject()

	/**
	 * The seen set of a user, narrowed by register and schema and capped; unread among a list.
	 *
	 * @return void
	 */
	public function testSeenSetAndUnreadAmong(): void {
		$this->seen(user: 'ines', object: 'obj-a', register: 'r1', schema: 's1');
		$this->seen(user: 'ines', object: 'obj-b', register: 'r1', schema: 's2');
		$this->seen(user: 'ines', object: 'obj-c', register: 'r2', schema: 's1');
		$this->seen(user: 'karel', object: 'obj-d', register: 'r1', schema: 's1');

		$sorted = static function (array $uuids): array {
			sort($uuids);
			return $uuids;
		};

		$this->assertSame(['obj-a', 'obj-b', 'obj-c'], $sorted($this->readStates->uuidsForUser(userId: 'ines')));
		$this->assertSame(['obj-a', 'obj-b'], $sorted($this->readStates->uuidsForUser(userId: 'ines', query: new ListQuery(limit: 10, filters: ['register' => 'r1']))));
		$this->assertSame(['obj-a'], $this->readStates->uuidsForUser(userId: 'ines', query: new ListQuery(limit: 10, filters: ['register' => 'r1', 'schema' => 's1'])));
		$this->assertCount(2, $this->readStates->uuidsForUser(userId: 'ines', query: new ListQuery(limit: 2)));

		$this->assertSame(['obj-d', 'obj-x'], $this->readStates->unreadAmong(userId: 'ines', objectUuids: ['obj-a', 'obj-d', 'obj-c', 'obj-x']));
		$this->assertSame([], $this->readStates->unreadAmong(userId: 'ines', objectUuids: []));
	}//end testSeenSetAndUnreadAmong()

	/**
	 * Mark unread removes one user's row; invalidate removes everyone's but the editor's.
	 *
	 * @return void
	 */
	public function testMarkUnreadAndInvalidate(): void {
		foreach (['ines', 'karel', 'piet'] as $user) {
			$this->seen(user: $user, object: 'obj-a');
		}

		$this->seen(user: 'ines', object: 'obj-b');
		$this->seen(user: 'piet', object: 'obj-b');

		$this->assertTrue($this->readStates->markUnread(userId: 'piet', objectUuid: 'obj-a'));
		$this->assertFalse($this->readStates->markUnread(userId: 'piet', objectUuid: 'obj-a'));
		$this->assertNotNull($this->readStates->findOne(userId: 'piet', objectUuid: 'obj-b'));

		$this->assertSame(1, $this->readStates->invalidate(objectUuid: 'obj-a', exceptUserId: 'ines'));
		$this->assertNotNull($this->readStates->findOne(userId: 'ines', objectUuid: 'obj-a'));
		$this->assertNull($this->readStates->findOne(userId: 'karel', objectUuid: 'obj-a'));

		$this->assertSame(1, $this->readStates->invalidate(objectUuid: 'obj-a', exceptUserId: ''));
		$this->assertNotNull($this->readStates->findOne(userId: 'ines', objectUuid: 'obj-b'));
	}//end testMarkUnreadAndInvalidate()

	/**
	 * Store a calendar link.
	 *
	 * @param string $object   The object uuid.
	 * @param string $event    The event uid.
	 * @param string $calendar The calendar uri.
	 * @param string $start    The event start.
	 *
	 * @return CalendarLink
	 */
	private function calendarLink(string $object, string $event, string $calendar, string $start): CalendarLink {
		$link = new CalendarLink();
		$link->setObjectUuid($object);
		$link->setRegisterId(1);
		$link->setSchemaId(2);
		$link->setCalendarUri($calendar);
		$link->setEventUid($event);
		$link->setEventUri($event . '.ics');
		$link->setSummary($object . '/' . $event . '@' . $calendar);
		$link->setDtstart(new DateTime($start));
		$link->setLinkedBy('ines');
		$link->setLinkedAt(new DateTime('2026-12-01 09:00:00'));

		return $this->calendarLinks->insert($link);
	}//end calendarLink()

	/**
	 * An object's calendar links by start, by event, by event and calendar, and the delete.
	 *
	 * @return void
	 */
	public function testCalendarLinks(): void {
		$this->calendarLink(object: 'obj-a', event: 'ev-2', calendar: 'work', start: '2026-12-10 09:00:00');
		$this->calendarLink(object: 'obj-a', event: 'ev-1', calendar: 'work', start: '2026-12-05 09:00:00');
		$this->calendarLink(object: 'obj-b', event: 'ev-1', calendar: 'home', start: '2026-12-05 09:00:00');
		$this->calendarLink(object: 'obj-b', event: 'ev-1', calendar: 'work', start: '2026-12-05 09:00:00');
		$this->calendarLink(object: 'obj-b', event: 'ev-3', calendar: 'work', start: '2026-12-06 09:00:00');

		$summaries = static fn (array $links): array => array_map(static fn (CalendarLink $link): ?string => $link->getSummary(), $links);

		$this->assertSame(['obj-a/ev-1@work', 'obj-a/ev-2@work'], $summaries($this->calendarLinks->findByObjectUuid(objectUuid: 'obj-a')));
		$this->assertSame('obj-a/ev-2@work', $this->calendarLinks->findByObjectAndEvent(objectUuid: 'obj-a', eventUid: 'ev-2')->getSummary());
		$this->assertSame(
			['obj-a/ev-1@work', 'obj-b/ev-1@home', 'obj-b/ev-1@work'],
			$summaries($this->calendarLinks->findByEventUid(eventUid: 'ev-1'))
		);
		$this->assertSame(
			['obj-a/ev-1@work', 'obj-b/ev-1@work'],
			$summaries($this->calendarLinks->findByEventUid(eventUid: 'ev-1', calendarUri: 'work'))
		);
		$this->assertSame('obj-b/ev-1@home', $this->calendarLinks->findLink(objectUuid: 'obj-b', eventUid: 'ev-1', calendarUri: 'home')?->getSummary());
		$this->assertNull($this->calendarLinks->findLink(objectUuid: 'obj-a', eventUid: 'ev-1', calendarUri: 'home'));

		$this->assertSame(2, $this->calendarLinks->deleteByObjectAndEvent(objectUuid: 'obj-b', eventUid: 'ev-1'));
		$this->assertSame(['obj-a/ev-1@work'], $summaries($this->calendarLinks->findByEventUid(eventUid: 'ev-1')));
		$this->assertSame(['obj-b/ev-3@work'], $summaries($this->calendarLinks->findByObjectUuid(objectUuid: 'obj-b')));

		$this->expectException(DoesNotExistException::class);
		$this->calendarLinks->findByObjectAndEvent(objectUuid: 'obj-b', eventUid: 'ev-1');
	}//end testCalendarLinks()
}//end class
