<?php

/**
 * EmailLinkReconciler: links to mail Mail no longer stores are repointed or removed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLink\EmailLinkAccountQueries;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Service\EmailLinkReconciler;
use OCA\OpenRegister\Service\EntityLink;
use OCA\OpenRegister\Service\LinkedEntityServiceInterface;
use OCP\AppFramework\Db\Entity;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\EmailLinkReconciler::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\MailTableQueries::class)]
#[UsesClass(\OCA\OpenRegister\Service\EntityLink::class)]
class EmailLinkReconcilerTest extends TestCase {

	/** @var array<int, array{0: int, 1: string}> Repointed links: link id => [message id, uid]. */
	private array $repointed = [];

	/** @var int[] Removed link ids. */
	private array $removed = [];

	/** @var array<int, mixed> Scalar parameters bound, in order. */
	private array $accounts = [];

	/** @var array<int, array{0: string, 1: array<int, mixed>}> Mail queries run: [kind, ids asked]. */
	private array $asked = [];

	/** @var list<string> Object relation writes, as "add|remove object entityId". */
	private array $relations = [];

	/** @var bool Whether relation writes are refused. */
	private bool $refuseRelations = false;

	/** @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject|null The reconciler's logger. */
	private ?LoggerInterface $logger = null;

	/** @var int|null The Mail message id stored under the released mailbox and uid. */
	private ?int $releasedRow = null;

	/**
	 * A link of account 3.
	 *
	 * @param int         $id            The link id.
	 * @param int         $mailMessageId The Mail message id.
	 * @param string|null $rfcMessageId  The `Message-ID`.
	 * @param string      $objectUuid    The linked object.
	 * @param string      $uid           The IMAP uid.
	 */
	private function link(int $id, int $mailMessageId, ?string $rfcMessageId, string $objectUuid = 'obj-1', string $uid = '1'): EmailLink {
		$link = new EmailLink();
		$link->setId($id);
		$link->setObjectUuid($objectUuid);
		$link->setMailAccountId(3);
		$link->setMailMessageId($mailMessageId);
		$link->setMailMessageUid($uid);
		$link->setRfcMessageId($rfcMessageId);
		return $link;
	}

	/**
	 * The reconciler over the given links and Mail's stored messages.
	 *
	 * @param EmailLink[]                                          $links  The account's links.
	 * @param array<int, array{uid: int, messageId: string|null}> $stored Mail's message rows of account 3, by id.
	 */
	private function reconciler(array $links, array $stored): EmailLinkReconciler {
		$accountLinks = $this->createMock(EmailLinkAccountQueries::class);
		$accountLinks->method('findByMailAccount')->with(3)->willReturn($links);
		$accountLinks->method('repointToMessage')->willReturnCallback(
			function (int $linkId, int $mailMessageId, string $mailMessageUid): int {
				$this->repointed[$linkId] = [$mailMessageId, $mailMessageUid];
				return 1;
			}
		);
		$mapper = $this->createMock(EmailLinkMapperInterface::class);
		$mapper->method('delete')->willReturnCallback(
			function (Entity $link): Entity {
				$this->removed[] = $link->getId();
				return $link;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->mailQuery(stored: $stored));

		$objectLinks = $this->createMock(LinkedEntityServiceInterface::class);
		foreach (['add' => 'addLink', 'remove' => 'removeLink'] as $verb => $method) {
			$objectLinks->method($method)->willReturnCallback(
				function (string $objectUuid, EntityLink $link) use ($verb): array {
					if ($this->refuseRelations === true) {
						throw new RuntimeException('not allowed');
					}

					$this->relations[] = $verb . ' ' . $objectUuid . ' ' . $link->type . ':' . $link->entityId;
					return [];
				}
			);
		}

		$this->logger = $this->createMock(LoggerInterface::class);

		return new EmailLinkReconciler(accountLinks: $accountLinks, links: $mapper, objectLinks: $objectLinks, db: $db, logger: $this->logger);
	}

	/**
	 * A query over Mail's messages: by local id, or by `Message-ID` within the account.
	 *
	 * @param array<int, array{uid: int, messageId: string|null}> $stored Mail's message rows, by id.
	 */
	private function mailQuery(array $stored): IQueryBuilder {
		$kind = null;
		$values = [];
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnCallback(
			function (string ...$columns) use ($qb, &$kind): IQueryBuilder {
				$kind = match (true) {
					$columns === ['id'] => 'row',
					$columns[0] === 'id' => 'byId',
					default => 'byRfcId',
				};
				return $qb;
			}
		);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value) use (&$values): string {
				if (is_array($value) === true) {
					$values = $value;
				} else {
					$this->accounts[] = $value;
				}

				return ':p';
			}
		);
		foreach (['from', 'where', 'andWhere', 'innerJoin', 'orderBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$kind, &$values, $stored): IResult {
				$this->asked[] = [$kind, $values];
				$rows = [];
				if ($kind === 'row' && $this->releasedRow !== null) {
					$rows[] = ['id' => (string) $this->releasedRow];
				}

				foreach ($stored as $id => $row) {
					$match = ($kind === 'row') ? false : (($kind === 'byId') ? in_array($id, $values, true) : in_array($row['messageId'], $values, true));
					if ($match === true) {
						$rows[] = ['id' => (string) $id, 'uid' => (string) $row['uid'], 'message_id' => $row['messageId']];
					}
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($rows);
				$result->method('fetch')->willReturn($rows[0] ?? false);
				return $result;
			}
		);

		return $qb;
	}

	public function testALinkWhoseMessageIsStillStoredIsKept(): void {
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>')],
			stored: [10 => ['uid' => 5, 'messageId' => '<a@x>']]
		);

		$this->assertSame(['kept' => 1, 'repointed' => 0, 'removed' => 0], $reconciler->reconcileAccount(mailAccountId: 3));
		$this->assertSame([], $this->removed);
		$this->assertSame([['byId', [10]]], $this->asked);
	}

	public function testALinkWithoutAStoredCopyWaitsForMailsNextSync(): void {
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>'), $this->link(id: 2, mailMessageId: 20, rfcMessageId: null)],
			stored: []
		);

		$this->assertSame(['kept' => 2, 'repointed' => 0, 'removed' => 0], $reconciler->reconcileAccount(mailAccountId: 3));
		$this->assertSame([], $this->removed);
		$this->assertSame([], $this->repointed);
		$this->assertSame([], $this->relations);
	}

	public function testARefusedRelationWriteIsLoggedAndTheLinkStillMoves(): void {
		$this->refuseRelations = true;
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>')],
			stored: [44 => ['uid' => 9, 'messageId' => '<a@x>']]
		);
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('obj-1'));

		$this->assertSame(['kept' => 0, 'repointed' => 1, 'removed' => 0], $reconciler->reconcileAccount(mailAccountId: 3));
		$this->assertSame([1 => [44, '9']], $this->repointed);
	}

	public function testAnExpungedMessagesLinkWithoutAnotherCopyIsRemoved(): void {
		$this->releasedRow = 10;
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>'), $this->link(id: 2, mailMessageId: 20, rfcMessageId: '<b@x>')],
			stored: [10 => ['uid' => 15, 'messageId' => '<a@x>']]
		);

		$this->assertSame(['kept' => 1, 'repointed' => 0, 'removed' => 1], $reconciler->releaseMessage(mailAccountId: 3, mailboxId: 20, uid: 15));
		$this->assertSame([1], $this->removed);
		$this->assertSame(['remove obj-1 mail:3/10'], $this->relations);
		$this->assertSame(['row', []], $this->asked[0]);
		$this->assertSame([20, 15, 3], array_slice($this->accounts, 0, 3));
	}

	public function testAnExpungedMessagesLinkMovesToAnotherCopy(): void {
		$this->releasedRow = 10;
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>')],
			stored: [10 => ['uid' => 15, 'messageId' => '<a@x>'], 30 => ['uid' => 2, 'messageId' => '<a@x>']]
		);

		$this->assertSame(['kept' => 0, 'repointed' => 1, 'removed' => 0], $reconciler->releaseMessage(mailAccountId: 3, mailboxId: 20, uid: 15));
		$this->assertSame([1 => [30, '2']], $this->repointed);
	}

	public function testReleasingAMessageMailDoesNotStoreOnlyReconciles(): void {
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>')],
			stored: [10 => ['uid' => 15, 'messageId' => '<a@x>']]
		);

		$this->assertSame(['kept' => 1, 'repointed' => 0, 'removed' => 0], $reconciler->releaseMessage(mailAccountId: 3, mailboxId: 20, uid: 99));
		$this->assertSame([], $this->removed);
	}

	public function testALinkMovesToAnotherStoredCopyOfTheSameMail(): void {
		$reconciler = $this->reconciler(
			links: [$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>')],
			stored: [44 => ['uid' => 9, 'messageId' => '<a@x>'], 45 => ['uid' => 12, 'messageId' => '<a@x>']]
		);

		$this->assertSame(['kept' => 0, 'repointed' => 1, 'removed' => 0], $reconciler->reconcileAccount(mailAccountId: 3));
		$this->assertSame([1 => [44, '9']], $this->repointed);
		$this->assertSame([], $this->removed);
		$this->assertSame(['add obj-1 mail:3/44', 'remove obj-1 mail:3/10'], $this->relations);
		$this->assertSame(['byRfcId', ['<a@x>']], $this->asked[1]);
		$this->assertSame([3], $this->accounts);
	}

	public function testALinkIsRemovedWhenItsObjectAlreadyLinksTheSurvivingCopy(): void {
		$reconciler = $this->reconciler(
			links: [
				$this->link(id: 1, mailMessageId: 10, rfcMessageId: '<a@x>'),
				$this->link(id: 2, mailMessageId: 44, rfcMessageId: '<a@x>', uid: '9'),
				$this->link(id: 3, mailMessageId: 10, rfcMessageId: '<a@x>', objectUuid: 'obj-2'),
			],
			stored: [44 => ['uid' => 9, 'messageId' => '<a@x>']]
		);

		$this->assertSame(['kept' => 1, 'repointed' => 1, 'removed' => 1], $reconciler->reconcileAccount(mailAccountId: 3));
		$this->assertSame([1], $this->removed);
		$this->assertSame([3 => [44, '9']], $this->repointed);
	}

	public function testAnAccountWithoutLinksAsksMailNothing(): void {
		$reconciler = $this->reconciler(links: [], stored: [10 => ['uid' => 5, 'messageId' => '<a@x>']]);

		$this->assertSame(['kept' => 0, 'repointed' => 0, 'removed' => 0], $reconciler->reconcileAccount(mailAccountId: 3));
		$this->assertSame([], $this->asked);
	}
}
