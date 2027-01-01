<?php

/**
 * The email link mapper against the table the app's migrations create.
 *
 * EmailLinkMapperQueriesTest and the goldens pin the query shape on a mocked
 * query builder. These tests run the readers and writers as SQL on the migrated
 * `openregister_email_links` table: an object's mails newest first and paged,
 * the backfill walk over links without an RFC Message-ID, recording that id
 * once, a sender's mails, the objects one Message-ID is filed on, the lookup by
 * object, account, message id and uid, and the delete that checks the object.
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
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdMapper;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Db\MailMessageKey;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\EmailLinkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\MailMessageKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdMapper::class)]
class EmailLinkMapperMigratedTest extends TestCase {

	private EmailLinkMapper $mapper;

	/**
	 * The message-id queries, over the same table.
	 *
	 * @var EmailLinkMessageIdMapper
	 */
	private EmailLinkMessageIdMapper $messageIds;

	/**
	 * Link ids by subject, as stored.
	 *
	 * @var array<string, int>
	 */
	private array $ids = [];

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_email_links']);
		$this->mapper = new EmailLinkMapper(db: $database->idbConnection());
		$this->messageIds = new EmailLinkMessageIdMapper(db: $database->idbConnection());

		// [subject, object, account, message id, uid, sender, mail date, rfc id].
		$rows = [
			['m-1', 'obj-a', 1, 101, 'uid-101', 'ines@example.org', '2026-12-01 09:00:00', null],
			['m-2', 'obj-a', 1, 102, null, 'karel@example.org', '2026-12-03 09:00:00', '<r-2@example.org>'],
			['m-3', 'obj-b', 1, 103, 'uid-103', 'ines@example.org', '2026-12-02 09:00:00', null],
			['m-4', 'obj-a', 2, 101, 'uid-201', 'ines@example.org', '2026-12-02 10:00:00', null],
			['m-5', 'obj-b', 1, 0, null, 'karel@example.org', '2026-12-04 09:00:00', null],
			['m-6', 'obj-b', 1, 102, null, 'karel@example.org', '2026-12-03 09:00:00', '<r-2@example.org>'],
			['m-7', 'obj-b', 2, 102, 'uid-202', 'piet@example.org', '2026-11-20 09:00:00', '<r-2@example.org>'],
		];
		foreach ($rows as [$subject, $object, $account, $messageId, $uid, $sender, $date, $rfc]) {
			$link = new EmailLink();
			$link->setSubject($subject);
			$link->setObjectUuid($object);
			$link->setRegisterId(1);
			$link->setMailAccountId($account);
			$link->setMailMessageId($messageId);
			$link->setMailMessageUid($uid);
			$link->setSender($sender);
			$link->setMailDate(new DateTime($date));
			$link->setRfcMessageId($rfc);
			$link->setLinkedBy('ines');
			$link->setLinkedAt(new DateTime('2026-12-05 09:00:00'));
			$this->ids[$subject] = (int) $this->mapper->insert($link)->getId();
		}
	}//end setUp()

	/**
	 * The subjects of the given links, in the order they came back.
	 *
	 * @param EmailLink[] $links The links.
	 *
	 * @return string[]
	 */
	private static function subjects(array $links): array {
		return array_map(static fn (EmailLink $link): string => (string) $link->getSubject(), $links);
	}//end subjects()

	/**
	 * An object's mails come back newest first, paged; one link reads by id.
	 *
	 * @return void
	 */
	public function testObjectMailsNewestFirst(): void {
		$this->assertTrue($this->mapper->tableExists());
		$this->assertSame(['m-2', 'm-4', 'm-1'], self::subjects($this->mapper->findByObject(objectUuid: 'obj-a', query: new ListQuery(limit: ListQuery::UNBOUNDED))));
		$this->assertSame(['m-4'], self::subjects($this->mapper->findByObject(objectUuid: 'obj-a', query: new ListQuery(limit: 1, offset: 1))));
		$this->assertSame([], $this->mapper->findByObject(objectUuid: 'obj-none', query: new ListQuery(limit: ListQuery::UNBOUNDED)));
		$this->assertSame('m-3', $this->mapper->find(id: $this->ids['m-3'])->getSubject());
	}//end testObjectMailsNewestFirst()

	/**
	 * The backfill walk: links without a Message-ID and with a real message, after the cursor, capped.
	 *
	 * @return void
	 */
	public function testFindWithoutRfcMessageId(): void {
		$this->assertSame(['m-1', 'm-3', 'm-4'], self::subjects($this->messageIds->findWithoutRfcMessageId(afterId: 0, limit: 10)));
		$this->assertSame(['m-3'], self::subjects($this->messageIds->findWithoutRfcMessageId(afterId: $this->ids['m-1'], limit: 1)));
	}//end testFindWithoutRfcMessageId()

	/**
	 * A Message-ID is recorded once; a link that has one keeps it.
	 *
	 * @return void
	 */
	public function testRecordRfcMessageIdOnce(): void {
		$this->assertSame(1, $this->messageIds->recordRfcMessageId(linkId: $this->ids['m-1'], rfcMessageId: '<r-1@example.org>'));
		$this->assertSame(0, $this->messageIds->recordRfcMessageId(linkId: $this->ids['m-1'], rfcMessageId: '<other@example.org>'));
		$this->assertSame(0, $this->messageIds->recordRfcMessageId(linkId: $this->ids['m-2'], rfcMessageId: '<other@example.org>'));

		$this->assertSame('<r-1@example.org>', $this->mapper->find(id: $this->ids['m-1'])->getRfcMessageId());
		$this->assertSame('<r-2@example.org>', $this->mapper->find(id: $this->ids['m-2'])->getRfcMessageId());
	}//end testRecordRfcMessageIdOnce()

	/**
	 * A sender's mails newest first; the objects one Message-ID is filed on, each once.
	 *
	 * @return void
	 */
	public function testSenderAndMessageIdLookups(): void {
		$this->assertSame(['m-4', 'm-3', 'm-1'], self::subjects($this->mapper->findBySender(sender: 'ines@example.org')));

		$objects = $this->messageIds->objectUuidsByRfcMessageId(rfcMessageId: '<r-2@example.org>');
		sort($objects);
		$this->assertSame(['obj-a', 'obj-b'], $objects);
		$this->assertSame([], $this->messageIds->objectUuidsByRfcMessageId(rfcMessageId: '<none@example.org>'));
	}//end testSenderAndMessageIdLookups()

	/**
	 * The lookup by object and message, and by object, account, message id and uid (a null uid matches only null).
	 *
	 * @return void
	 */
	public function testFindByObjectAndMessageKeys(): void {
		$this->assertSame('m-2', $this->mapper->findByObjectAndMessage(objectUuid: 'obj-a', mailMessageId: 102)?->getSubject());
		$this->assertNull($this->mapper->findByObjectAndMessage(objectUuid: 'obj-a', mailMessageId: 103));

		$this->assertSame(
			'm-1',
			$this->mapper->findByObjectAccountMessageUid(objectUuid: 'obj-a', message: new MailMessageKey(mailAccountId: 1, mailMessageId: 101, mailMessageUid: 'uid-101'))?->getSubject()
		);
		$this->assertSame(
			'm-4',
			$this->mapper->findByObjectAccountMessageUid(objectUuid: 'obj-a', message: new MailMessageKey(mailAccountId: 2, mailMessageId: 101, mailMessageUid: 'uid-201'))?->getSubject()
		);
		$this->assertSame(
			'm-2',
			$this->mapper->findByObjectAccountMessageUid(objectUuid: 'obj-a', message: new MailMessageKey(mailAccountId: 1, mailMessageId: 102, mailMessageUid: null))?->getSubject()
		);
		$this->assertNull(
			$this->mapper->findByObjectAccountMessageUid(objectUuid: 'obj-a', message: new MailMessageKey(mailAccountId: 1, mailMessageId: 101, mailMessageUid: null))
		);
		$this->assertNull(
			$this->mapper->findByObjectAccountMessageUid(objectUuid: 'obj-a', message: new MailMessageKey(mailAccountId: 1, mailMessageId: 101, mailMessageUid: 'uid-other'))
		);
	}//end testFindByObjectAndMessageKeys()

	/**
	 * A link is deleted only through its own object.
	 *
	 * @return void
	 */
	public function testDeleteByObjectAndId(): void {
		$this->assertSame(0, $this->mapper->deleteByObjectAndId(objectUuid: 'obj-b', linkId: $this->ids['m-1']));
		$this->assertSame(1, $this->mapper->deleteByObjectAndId(objectUuid: 'obj-a', linkId: $this->ids['m-1']));

		$this->expectException(DoesNotExistException::class);
		$this->mapper->find(id: $this->ids['m-1']);
	}//end testDeleteByObjectAndId()
}//end class
