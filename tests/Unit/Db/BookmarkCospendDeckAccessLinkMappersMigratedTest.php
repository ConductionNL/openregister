<?php

/**
 * The bookmark, Cospend, Deck and access link mappers against their migrated tables.
 *
 * BookmarkLinkMapper, CospendLinkMapper, DeckLinkMapper and AccessLinkMapper
 * were only reached through mocked query builders or the services above them.
 * These tests run their queries as SQL on the tables the migrations create: an
 * object's links newest first, one link by its key (Cospend by entry type,
 * project and bill, a bill-less entry matched on a NULL bill), deleted by key
 * and per object; a board's Deck links newest first; access links by anchor,
 * uuid and id, per creator and per subject newest first.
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
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapper;
use OCA\OpenRegister\Db\BookmarkLink;
use OCA\OpenRegister\Db\BookmarkLinkMapper;
use OCA\OpenRegister\Db\CospendEntryKey;
use OCA\OpenRegister\Db\CospendLink;
use OCA\OpenRegister\Db\CospendLinkMapper;
use OCA\OpenRegister\Db\DeckLink;
use OCA\OpenRegister\Db\DeckLinkMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\BookmarkLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\CospendLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\DeckLinkMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\AccessLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\BookmarkLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\CospendEntryKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\CospendLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\DeckLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\ObjectKeyLinkTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\FindLinksByObjectUuidTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\DeleteLinksByObjectUuidTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class BookmarkCospendDeckAccessLinkMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			['openregister_bookmark_links', 'openregister_cospend_links', 'openregister_deck_links', 'openregister_access_links']
		);
	}//end setUp()

	/**
	 * An object's bookmark links list newest first; one is found and deleted by bookmark id; all go per object.
	 *
	 * @return void
	 */
	public function testBookmarkLinksFoundListedAndDeleted(): void {
		$mapper = new BookmarkLinkMapper(db: $this->database->idbConnection());
		foreach ([['o1', 1, '2026-01-01'], ['o1', 2, '2026-01-03'], ['o1', 3, '2026-01-02'], ['o2', 1, '2026-01-04']] as [$object, $bookmark, $at]) {
			$row = new BookmarkLink();
			$row->setObjectUuid($object);
			$row->setRegisterId(5);
			$row->setBookmarkId($bookmark);
			$row->setTitle("$object-$bookmark");
			$row->setLinkedBy('alice');
			$row->setLinkedAt(new DateTime($at));
			$mapper->insert($row);
		}

		$titles = static fn (array $rows): array => array_map(static fn (BookmarkLink $row): string => (string) $row->getTitle(), $rows);
		self::assertSame(['o1-2', 'o1-3', 'o1-1'], $titles($mapper->findByObjectUuid(objectUuid: 'o1')));
		self::assertSame('o2-1', $mapper->findByObjectAndBookmark(objectUuid: 'o2', bookmarkId: 1)->getTitle());
		self::assertNull($mapper->findByObjectAndBookmark(objectUuid: 'o2', bookmarkId: 2));

		self::assertSame(1, $mapper->deleteByObjectAndBookmark(objectUuid: 'o1', bookmarkId: 1));
		self::assertSame(0, $mapper->deleteByObjectAndBookmark(objectUuid: 'o1', bookmarkId: 1));
		self::assertNotNull($mapper->findByObjectAndBookmark(objectUuid: 'o2', bookmarkId: 1));
		self::assertSame(2, $mapper->deleteByObjectUuid(objectUuid: 'o1'));
		self::assertSame([], $mapper->findByObjectUuid(objectUuid: 'o1'));
		self::assertSame(['o2-1'], $titles($mapper->findByObjectUuid(objectUuid: 'o2')));
	}//end testBookmarkLinksFoundListedAndDeleted()

	/**
	 * A Cospend duplicate matches entry type, project and bill (a bill-less key on a NULL bill); delete is by entry id.
	 *
	 * @return void
	 */
	public function testCospendDuplicatesMatchTheWholeKey(): void {
		$mapper = new CospendLinkMapper(db: $this->database->idbConnection());
		$ids    = [];
		foreach ([['project', 'p1', null], ['bill', 'p1', 7], ['bill', 'p1', 8], ['bill', 'p2', 7]] as [$type, $project, $bill]) {
			$row = new CospendLink();
			$row->setObjectUuid('o1');
			$row->setRegisterId(1);
			$row->setEntryType($type);
			$row->setProjectId($project);
			$row->setBillId($bill);
			$row->setName("$type-$project-".($bill ?? 'none'));
			$row->setLinkedBy('alice');
			$row->setLinkedAt(new DateTime('2026-01-01'));
			$ids[] = (int) $mapper->insert($row)->getId();
		}

		self::assertSame('project-p1-none', $mapper->findDuplicate(objectUuid: 'o1', entry: new CospendEntryKey('project', 'p1'))->getName());
		self::assertSame('bill-p1-8', $mapper->findDuplicate(objectUuid: 'o1', entry: (new CospendEntryKey('bill', 'p1'))->withBill(8))->getName());
		self::assertSame('bill-p2-7', $mapper->findDuplicate(objectUuid: 'o1', entry: (new CospendEntryKey('bill', 'p2'))->withBill(7))->getName());
		self::assertNull($mapper->findDuplicate(objectUuid: 'o1', entry: new CospendEntryKey('bill', 'p1')));
		self::assertNull($mapper->findDuplicate(objectUuid: 'o1', entry: (new CospendEntryKey('bill', 'p1'))->withBill(9)));
		self::assertNull($mapper->findDuplicate(objectUuid: 'o2', entry: new CospendEntryKey('project', 'p1')));

		self::assertSame(0, $mapper->deleteByObjectAndId(objectUuid: 'o2', entryId: $ids[1]));
		self::assertSame(1, $mapper->deleteByObjectAndId(objectUuid: 'o1', entryId: $ids[1]));
		self::assertCount(3, $mapper->findByObjectUuid(objectUuid: 'o1'));
	}//end testCospendDuplicatesMatchTheWholeKey()

	/**
	 * Deck links are found by id and by object and card, listed per board newest first, and deleted by card.
	 *
	 * @return void
	 */
	public function testDeckLinksByIdBoardAndCard(): void {
		$mapper = new DeckLinkMapper(db: $this->database->idbConnection());
		$ids    = [];
		foreach ([['o1', 10, 100, '2026-01-01'], ['o1', 10, 101, '2026-01-03'], ['o2', 10, 100, '2026-01-02'], ['o2', 11, 102, '2026-01-04']] as [$object, $board, $card, $at]) {
			$row = new DeckLink();
			$row->setObjectUuid($object);
			$row->setRegisterId(1);
			$row->setBoardId($board);
			$row->setStackId(1);
			$row->setCardId($card);
			$row->setCardTitle("$object-$card");
			$row->setLinkedBy('alice');
			$row->setLinkedAt(new DateTime($at));
			$ids[] = (int) $mapper->insert($row)->getId();
		}

		$titles = static fn (array $rows): array => array_map(static fn (DeckLink $row): string => (string) $row->getCardTitle(), $rows);
		self::assertSame('o1-101', $mapper->find(id: $ids[1])->getCardTitle());
		self::assertSame(['o1-101', 'o2-100', 'o1-100'], $titles($mapper->findByBoardId(boardId: 10)));
		self::assertSame(['o2-102'], $titles($mapper->findByBoardId(boardId: 11)));
		self::assertSame('o2-100', $mapper->findByObjectAndCard(objectUuid: 'o2', cardId: 100)->getCardTitle());
		self::assertNull($mapper->findByObjectAndCard(objectUuid: 'o2', cardId: 101));

		self::assertSame(1, $mapper->deleteByObjectAndCard(objectUuid: 'o1', cardId: 100));
		self::assertNotNull($mapper->findByObjectAndCard(objectUuid: 'o2', cardId: 100));
		self::assertSame(['o1-101'], $titles($mapper->findByObjectUuid(objectUuid: 'o1')));

		$this->expectException(DoesNotExistException::class);
		$mapper->find(id: $ids[0]);
	}//end testDeckLinksByIdBoardAndCard()

	/**
	 * Access links are found by anchor, uuid and id (null when absent), listed per creator and per subject newest first.
	 *
	 * @return void
	 */
	public function testAccessLinksFoundAndListed(): void {
		$mapper = new AccessLinkMapper(db: $this->database->idbConnection());
		$ids    = [];
		foreach ([['a1', 'alice', 'object', 'o1'], ['a2', 'alice', 'object', 'o2'], ['a3', 'bob', 'object', 'o1'], ['a4', 'alice', 'case', 'o1']] as [$anchor, $creator, $type, $subject]) {
			$row = new AccessLink();
			$row->setUuid("uuid-$anchor");
			$row->setAnchor($anchor);
			$row->setSubjectType($type);
			$row->setSubjectId($subject);
			$row->setCapabilities('read');
			$row->setCreatedBy($creator);
			$row->setCreated(new DateTime('2026-01-01'));
			$row->setExpiresAt(new DateTime('2027-01-01'));
			$ids[] = (int) $mapper->insert($row)->getId();
		}

		self::assertSame('uuid-a2', $mapper->findByAnchor(anchor: 'a2')->getUuid());
		self::assertSame('a3', $mapper->findByUuid(uuid: 'uuid-a3')->getAnchor());
		self::assertSame('a4', $mapper->findById(id: $ids[3])->getAnchor());
		self::assertNull($mapper->findByAnchor(anchor: 'a9'));
		self::assertNull($mapper->findByUuid(uuid: 'uuid-a9'));
		self::assertNull($mapper->findById(id: 999));

		$anchors = static fn (array $rows): array => array_map(static fn (AccessLink $row): string => (string) $row->getAnchor(), $rows);
		self::assertSame(['a4', 'a2', 'a1'], $anchors($mapper->findByCreator(userId: 'alice')));
		self::assertSame(['a3', 'a1'], $anchors($mapper->findBySubject(subjectType: 'object', subjectId: 'o1')));
		self::assertSame(['a4'], $anchors($mapper->findBySubject(subjectType: 'case', subjectId: 'o1')));
		self::assertSame([], $mapper->findBySubject(subjectType: 'case', subjectId: 'o2'));
	}//end testAccessLinksFoundAndListed()
}//end class
