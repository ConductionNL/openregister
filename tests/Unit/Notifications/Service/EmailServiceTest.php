<?php

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use Exception;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Notifications\Service\EmailLinkedSchemas;
use OCA\OpenRegister\Notifications\Service\EmailMailAppReader;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCP\App\IAppManager;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Notifications\Service\EmailLinkRequest;

class EmailServiceTest extends TestCase {
	private EmailLinkMapper&MockObject $emailLinkMapper;
	private IAppManager&MockObject $appManager;
	private IDBConnection&MockObject $db;
	private IUserSession&MockObject $userSession;
	private LoggerInterface&MockObject $logger;
	private EmailService $service;

	protected function setUp(): void {
		$this->emailLinkMapper = $this->getMockBuilder(EmailLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObject', 'countByObjectUuid', 'findBySender', 'findByObjectAndMessage', 'deleteByObjectUuid', 'insert', 'delete', 'find'])
			->getMock();
		$this->appManager = $this->createMock(IAppManager::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new EmailService(
			$this->emailLinkMapper,
			new EmailMailAppReader($this->appManager, $this->db, $this->userSession),
			new EmailLinkedSchemas(
				$this->createMock(\OCA\OpenRegister\Db\SchemaMapper::class),
				$this->createMock(\OCA\OpenRegister\Db\MagicMapper::class)
			),
			$this->logger
		);
	}

	private function createUser(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	public function testIsMailAvailableReturnsTrueWhenEnabled(): void {
		$this->appManager->method('isEnabledForUser')->with('mail')->willReturn(true);
		$this->assertTrue($this->service->isMailAvailable());
	}

	public function testIsMailAvailableReturnsFalseWhenDisabled(): void {
		$this->appManager->method('isEnabledForUser')->with('mail')->willReturn(false);
		$this->assertFalse($this->service->isMailAvailable());
	}

	public function testGetEmailsForObjectReturnsResults(): void {
		$link = new EmailLink();
		$link->setObjectUuid('abc-123');
		$link->setSubject('Test');

		$this->emailLinkMapper->method('findByObject')->with('abc-123', new ListQuery(limit: 10, offset: 0))->willReturn([$link]);
		$this->emailLinkMapper->method('countByObjectUuid')->with('abc-123')->willReturn(1);

		$result = $this->service->getEmailsForObject('abc-123', new ListQuery(limit: 10, offset: 0));

		$this->assertSame(1, $result['total']);
		$this->assertCount(1, $result['results']);
		$this->assertSame('Test', $result['results'][0]['subject']);
	}

	public function testGetEmailsForObjectReturnsEmpty(): void {
		$this->emailLinkMapper->method('findByObject')->willReturn([]);
		$this->emailLinkMapper->method('countByObjectUuid')->willReturn(0);

		$result = $this->service->getEmailsForObject('nonexistent');

		$this->assertSame(0, $result['total']);
		$this->assertSame([], $result['results']);
	}

	public function testLinkEmailThrowsOnDuplicate(): void {
		$existing = new EmailLink();
		$this->emailLinkMapper->method('findByObjectAndMessage')->willReturn($existing);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Email already linked to this object');

		$this->service->linkEmail(new EmailLinkRequest(objectUuid: 'abc-123', registerId: 5, mailAccountId: 1, mailMessageId: 42));
	}

	/**
	 * Linking a Mail message keeps the sender's display name Mail holds (the
	 * From recipient's label) beside the address.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-link-sender-name-and-details/spec.md#requirement-an-email-link-carries-the-senders-display-name
	 *
	 * @spec openspec/specs/email-link-sender-name-and-details/spec.md#scenario-linking-a-mail-message
	 */
	public function testLinkEmailKeepsTheSenderNameFromMail(): void {
		$this->emailLinkMapper->method('findByObjectAndMessage')->willReturn(null);
		$this->userSession->method('getUser')->willReturn($this->createUser(uid: 'pieter'));

		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		foreach (['select', 'addSelect', 'from', 'leftJoin', 'where', 'andWhere', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}
		$qb->method('expr')->willReturn($expr);
		$qb->method('createFunction')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IQueryFunction::class));
		$qb->method('getSQL')->willReturn('');
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->method('fetch')->willReturn([
			'uid' => '44', 'subject' => 'Aanvulling op Woo-verzoek', 'sent_at' => 1760512500,
			'sender_email' => 'sanne.devries@zuiddrecht.example', 'sender_label' => 'Sanne de Vries',
			'message_id' => '<a1@zuiddrecht.example>',
		]);
		$qb->method('executeQuery')->willReturn($result);
		$this->db->method('getQueryBuilder')->willReturn($qb);
		$this->emailLinkMapper->method('insert')->willReturnArgument(0);

		$link = $this->service->linkEmail(new EmailLinkRequest(objectUuid: 'abc-123', registerId: 5, mailAccountId: 4, mailMessageId: 44));

		$this->assertSame('sanne.devries@zuiddrecht.example', $link->getSender());
		$this->assertSame('Sanne de Vries', $link->getSenderName());
		$this->assertSame('<a1@zuiddrecht.example>', $link->getRfcMessageId());
	}

	/**
	 * A message the Mail app does not hold is refused with 404 and nothing is stored.
	 *
	 * @return void
	 */
	public function testLinkEmailRefusesAMessageMailDoesNotHave(): void {
		$this->emailLinkMapper->method('findByObjectAndMessage')->willReturn(null);
		$this->db->method('getQueryBuilder')->willReturn($this->mailQuery(row: false));
		$this->emailLinkMapper->expects($this->never())->method('insert');

		$this->expectExceptionCode(404);

		$this->service->linkEmail(new EmailLinkRequest(objectUuid: 'abc-123', registerId: 5, mailAccountId: 4, mailMessageId: 44));
	}

	/**
	 * Without a signed-in user nothing is stored.
	 *
	 * @return void
	 */
	public function testLinkEmailRefusesWithoutAUser(): void {
		$this->emailLinkMapper->method('findByObjectAndMessage')->willReturn(null);
		$this->userSession->method('getUser')->willReturn(null);
		$this->db->method('getQueryBuilder')->willReturn($this->mailQuery(row: ['uid' => '44', 'subject' => 'S']));
		$this->emailLinkMapper->expects($this->never())->method('insert');

		$this->expectExceptionMessage('No user logged in');

		$this->service->linkEmail(new EmailLinkRequest(objectUuid: 'abc-123', registerId: 5, mailAccountId: 4, mailMessageId: 44));
	}

	/**
	 * The stored link carries the object, register, account, message and the linking user.
	 *
	 * @return void
	 */
	public function testLinkEmailStoresWhatWasAskedAndWhoAsked(): void {
		$this->emailLinkMapper->method('findByObjectAndMessage')->willReturn(null);
		$this->userSession->method('getUser')->willReturn($this->createUser(uid: 'pieter'));
		$this->db->method('getQueryBuilder')->willReturn($this->mailQuery(row: ['uid' => '44', 'subject' => 'S', 'sent_at' => 1760512500]));
		$this->emailLinkMapper->method('insert')->willReturnArgument(0);

		$link = $this->service->linkEmail(new EmailLinkRequest(objectUuid: 'abc-123', registerId: 5, mailAccountId: 4, mailMessageId: 44));

		$this->assertSame('abc-123', $link->getObjectUuid());
		$this->assertSame(5, $link->getRegisterId());
		$this->assertSame(4, $link->getMailAccountId());
		$this->assertSame(44, $link->getMailMessageId());
		$this->assertSame('pieter', $link->getLinkedBy());
		$this->assertSame('S', $link->getSubject());
		$this->assertNotNull($link->getLinkedAt());
		$this->assertNotNull($link->getMailDate());
	}

	/**
	 * A query builder answering one Mail message row, or false for none.
	 *
	 * @param array<string, mixed>|false $row The row.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryBuilder&MockObject The builder.
	 */
	private function mailQuery(array|false $row): \OCP\DB\QueryBuilder\IQueryBuilder&MockObject {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		foreach (['select', 'addSelect', 'from', 'leftJoin', 'where', 'andWhere', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}
		$qb->method('expr')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class));
		$qb->method('createFunction')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IQueryFunction::class));
		$qb->method('getSQL')->willReturn('');
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->method('fetch')->willReturn($row);
		$qb->method('executeQuery')->willReturn($result);

		return $qb;
	}

	public function testUnlinkEmailSuccess(): void {
		$link = new EmailLink();
		$this->emailLinkMapper->method('find')->with(7)->willReturn($link);
		$this->emailLinkMapper->expects($this->once())->method('delete')->with($link);

		$this->service->unlinkEmail(7);
	}

	public function testUnlinkEmailNotFound(): void {
		$this->emailLinkMapper->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException(''));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Email link not found');

		$this->service->unlinkEmail(999);
	}

	public function testSearchBySenderReturnLinks(): void {
		$link = new EmailLink();
		$link->setObjectUuid('abc-123');
		$link->setSender('sender@test.local');

		$this->emailLinkMapper->method('findBySender')->with('sender@test.local')->willReturn([$link]);

		$results = $this->service->searchBySender('sender@test.local');

		$this->assertCount(1, $results);
		$this->assertSame('sender@test.local', $results[0]['sender']);
	}

	public function testDeleteLinksForObject(): void {
		$this->emailLinkMapper->expects($this->once())
			->method('deleteByObjectUuid')
			->with('abc-123')
			->willReturn(3);

		$count = $this->service->deleteLinksForObject('abc-123');

		$this->assertSame(3, $count);
	}

	// ── IDOR: sender search is scoped to the caller's own Mail accounts ──

	public function testSearchBySenderNewPathScopesToSessionUser(): void {
		// Legacy table empty → the new Mail-scanning path runs.
		$this->emailLinkMapper->method('findBySender')->willReturn([]);
		$this->appManager->method('isEnabledForUser')->willReturn(true);

		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		// The scan query MUST bind the session UID (scoped to the caller's
		// accounts); assert the executed params include it.
		$stmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
		$stmt->method('fetch')->willReturn(false);
		$this->db->expects($this->once())
			->method('prepare')
			->with($this->stringContains('ma.user_id = ?'))
			->willReturn($stmt);
		$stmt->expects($this->once())
			->method('execute')
			->with(['sender@test.local', 'alice']);

		$result = $this->service->searchBySender('sender@test.local');

		$this->assertSame([], $result);
	}

	public function testSearchBySenderNewPathRejectsAnonymous(): void {
		$this->emailLinkMapper->method('findBySender')->willReturn([]);
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->userSession->method('getUser')->willReturn(null);

		// No mailbox query is prepared for an anonymous session.
		$this->db->expects($this->never())->method('prepare');

		$this->assertSame([], $this->service->searchBySender('sender@test.local'));
	}
}
