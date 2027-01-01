<?php

/**
 * Keeps the email links of a Mail account in step with the messages Mail still stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLink\EmailLinkAccountQueries;
use OCP\DB\QueryBuilder\IQueryBuilder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repoints or removes the links of an account whose Mail message row is gone.
 *
 * A link names a local copy of a mail (Mail's message id); the RFC `Message-ID`
 * names the mail itself. When the copy is gone but another copy of the same
 * mail is still stored in the same account, the link moves to that copy, so
 * the object keeps a mail the user can open. A link whose object already
 * links that copy is removed as a duplicate. Without a copy the link is
 * removed only when its message is expunged: Mail drops the cached row of a
 * moved message too and stores the moved copy on its next sync, so such a
 * link waits for that copy. Copies in other accounts are not used: a link
 * belongs to one account, whose ownership is what every read of it checks.
 * The object's `_mail` relation, which the Mail sidebar reads, follows the
 * link: `{account}/{message}` moves with it or is dropped with it.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class EmailLinkReconciler {

	/**
	 * Ids per IN() list, below the 1000 some databases allow.
	 */
	private const CHUNK = 500;

	/**
	 * Constructor.
	 *
	 * @param EmailLinkAccountQueries      $accountLinks The links per Mail account; also removes a link.
	 * @param LinkedEntityServiceInterface $objectLinks  The objects' linked-entity relations.
	 * @param MailTableQueries             $mail         The Mail app's queries; its connection reaches
	 *                                                   the Mail app's tables.
	 * @param LoggerInterface              $logger       Logger for relations that cannot follow.
	 */
	public function __construct(
		private readonly EmailLinkAccountQueries $accountLinks,
		private readonly LinkedEntityServiceInterface $objectLinks,
		private readonly MailTableQueries $mail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Repoint the links of one Mail account whose message row is gone to a stored copy.
	 *
	 * Called after Mail removed or stored messages. A link without a stored copy
	 * is kept: a moved mail is stored again on Mail's next sync.
	 *
	 * @param int $mailAccountId The Mail account id.
	 *
	 * @return array{kept: int, repointed: int, removed: int} What happened to the account's links.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function reconcileAccount(int $mailAccountId): array {
		return $this->reconcile(mailAccountId: $mailAccountId, expungedId: 0);
	}//end reconcileAccount()

	/**
	 * Repoint or remove the links to a message Mail is about to expunge.
	 *
	 * The message leaves the account, so its links move to another stored copy
	 * of the same mail or are removed. The other links of the account are
	 * reconciled as by reconcileAccount().
	 *
	 * @param int $mailAccountId The Mail account id.
	 * @param int $mailboxId     The mailbox the message is expunged from.
	 * @param int $uid           The message's IMAP uid in that mailbox.
	 *
	 * @return array{kept: int, repointed: int, removed: int} What happened to the account's links.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function releaseMessage(int $mailAccountId, int $mailboxId, int $uid): array {
		$row = $this->mail->firstRowOf(qb: $this->messageRowQuery(mailboxId: $mailboxId, uid: $uid));
		$expungedId = 0;
		if ($row !== false) {
			$expungedId = (int) $row['id'];
		}

		return $this->reconcile(mailAccountId: $mailAccountId, expungedId: $expungedId);
	}//end releaseMessage()

	/**
	 * Reconcile the links of one account, treating one message row as already gone.
	 *
	 * @param int $mailAccountId The Mail account id.
	 * @param int $expungedId    The Mail message id leaving the account, or 0.
	 *
	 * @return array{kept: int, repointed: int, removed: int} What happened to the account's links.
	 */
	private function reconcile(int $mailAccountId, int $expungedId): array {
		$links = $this->accountLinks->findByMailAccount(mailAccountId: $mailAccountId);
		$gone  = $this->goneLinks(links: $links, expungedId: $expungedId);
		$round = [
			'copies'     => $this->storedCopies(mailAccountId: $mailAccountId, links: $gone, exceptId: $expungedId),
			'taken'      => array_fill_keys(array_map(fn (EmailLink $link): string => $this->linkKey(link: $link), $links), true),
			'expungedId' => $expungedId,
		];
		$settled = $this->settleGone(gone: $gone, round: $round);
		$settled['kept'] += (count($links) - count($gone));

		return $settled;
	}//end reconcile()

	/**
	 * Keep, repoint or remove each link whose message row is gone.
	 *
	 * The round holds the stored copies by `Message-ID`, the link keys in use and the expunged message id.
	 *
	 * @param list<EmailLink> $gone  The links without a stored message row.
	 * @param array           $round The copies, taken keys and expunged id of this reconcile.
	 *
	 * @psalm-param array{copies: array<string, array{id: int, uid: string}>, taken: array<string, true>, expungedId: int} $round
	 *
	 * @return array{kept: int, repointed: int, removed: int} What happened to those links.
	 */
	private function settleGone(array $gone, array $round): array {
		$tally = ['kept' => 0, 'repointed' => 0, 'removed' => 0];
		$taken = $round['taken'];
		foreach ($gone as $link) {
			$copy = ($round['copies'][(string) $link->getRfcMessageId()] ?? null);
			if ($copy === null && self::staysWithoutCopy(link: $link, expungedId: $round['expungedId']) === true) {
				$tally['kept']++;
				continue;
			}

			$tally[$this->settle(link: $link, copy: $copy, taken: $taken)]++;
		}

		return $tally;
	}//end settleGone()

	/**
	 * The links whose Mail message row is gone, counting the expunged message as gone.
	 *
	 * @param array<int, EmailLink> $links      The account's links.
	 * @param int                   $expungedId The Mail message id leaving the account, or 0.
	 *
	 * @return list<EmailLink> The links without a stored message row, in their order.
	 */
	private function goneLinks(array $links, int $expungedId): array {
		$stored = $this->storedMessageIds(links: $links);
		unset($stored[$expungedId]);

		return array_values(
			array_filter(
				$links,
				static fn (EmailLink $link): bool => isset($stored[(int) $link->getMailMessageId()]) === false
			)
		);
	}//end goneLinks()

	/**
	 * Repoint or remove one link whose message row is gone and that does not stay as it is.
	 *
	 * @param EmailLink                        $link  The link.
	 * @param array{id: int, uid: string}|null $copy  The stored copy of its mail, if any.
	 * @param array<string, true>              $taken The link keys in use; the repointed key is added.
	 *
	 * @return 'repointed'|'removed' What happened.
	 */
	private function settle(EmailLink $link, array|null $copy, array &$taken): string {
		if ($copy !== null && isset($taken[$this->keyOf(link: $link, copy: $copy)]) === false) {
			$taken[$this->keyOf(link: $link, copy: $copy)] = true;
			$this->accountLinks->repointToMessage(linkId: (int) $link->getId(), copy: $copy);
			$this->moveObjectRelation(link: $link, toMessageId: $copy['id']);
			return 'repointed';
		}

		$this->accountLinks->delete($link);
		$this->moveObjectRelation(link: $link, toMessageId: null);
		return 'removed';
	}//end settle()

	/**
	 * Whether a link with no stored copy stays: nothing is leaving, or another message is.
	 *
	 * @param EmailLink $link       The link.
	 * @param int       $expungedId The Mail message id leaving the account, or 0.
	 *
	 * @return bool
	 */
	private static function staysWithoutCopy(EmailLink $link, int $expungedId): bool {
		return $expungedId === 0 || (int) $link->getMailMessageId() !== $expungedId;
	}//end staysWithoutCopy()

	/**
	 * Move the object's `_mail` relation of a link to another message, or drop it.
	 *
	 * The relation write checks the current user's right to update the object;
	 * when it is refused, as in a background sync, the relation stays and the
	 * refusal is logged, while the link itself has already moved.
	 *
	 * @param EmailLink $link        The link, still naming its old message.
	 * @param int|null  $toMessageId The Mail message id it now names, or null when it is removed.
	 *
	 * @return void
	 */
	private function moveObjectRelation(EmailLink $link, ?int $toMessageId): void {
		$objectUuid = (string) $link->getObjectUuid();
		$account = (int) $link->getMailAccountId();
		try {
			if ($toMessageId !== null) {
				$this->objectLinks->addLink(objectUuid: $objectUuid, link: new EntityLink(type: 'mail', entityId: $account . '/' . $toMessageId));
			}

			$this->objectLinks->removeLink(
				objectUuid: $objectUuid,
				link: new EntityLink(type: 'mail', entityId: $account . '/' . (int) $link->getMailMessageId())
			);
		} catch (Throwable $e) {
			$this->logger->warning('[EmailLinkReconciler] mail relation of object ' . $objectUuid . ' not updated: ' . $e->getMessage());
		}
	}//end moveObjectRelation()

	/**
	 * The Mail message ids of the links that Mail still stores.
	 *
	 * @param EmailLink[] $links The links.
	 *
	 * @return array<int, true> The stored ids, as keys.
	 */
	private function storedMessageIds(array $links): array {
		$ids = array_values(array_unique(array_map(static fn (EmailLink $link): int => (int) $link->getMailMessageId(), $links)));
		$stored = [];
		foreach (array_chunk($ids, self::CHUNK) as $chunk) {
			foreach ($this->mail->rowsOf(qb: $this->mail->rfcMessageIdsQuery(messageIds: $chunk)) as $row) {
				$stored[(int) $row['id']] = true;
			}
		}

		return $stored;
	}//end storedMessageIds()

	/**
	 * The oldest stored copy in the account of each mail the links name by `Message-ID`.
	 *
	 * @param int         $mailAccountId The Mail account id.
	 * @param EmailLink[] $links         The links whose message is gone.
	 * @param int         $exceptId      A Mail message id that does not count as a copy, or 0.
	 *
	 * @return array<string, array{id: int, uid: string}> The copy, per `Message-ID`.
	 */
	private function storedCopies(int $mailAccountId, array $links, int $exceptId): array {
		$rfcIds = array_values(array_unique(array_filter(array_map(static fn (EmailLink $link): string => (string) $link->getRfcMessageId(), $links))));
		$copies = [];
		foreach (array_chunk($rfcIds, self::CHUNK) as $chunk) {
			foreach ($this->mail->rowsOf(qb: $this->copiesQuery(mailAccountId: $mailAccountId, rfcMessageIds: $chunk)) as $row) {
				if ((int) $row['id'] === $exceptId) {
					continue;
				}

				$copies[(string) $row['message_id']] ??= ['id' => (int) $row['id'], 'uid' => (string) $row['uid']];
			}
		}

		return $copies;
	}//end storedCopies()

	/**
	 * The query for the messages of one account that carry one of the given `Message-ID`s, oldest first.
	 *
	 * @param int      $mailAccountId The Mail account id.
	 * @param string[] $rfcMessageIds The `Message-ID`s, with their angle brackets.
	 *
	 * @return IQueryBuilder The query, selecting `id`, `uid` and `message_id`.
	 */
	private function copiesQuery(int $mailAccountId, array $rfcMessageIds): IQueryBuilder {
		$qb = $this->mail->db->getQueryBuilder();
		$qb->select('m.id', 'm.uid', 'm.message_id')
			->from('mail_messages', 'm')
			->innerJoin('m', 'mail_mailboxes', 'mb', $qb->expr()->eq('mb.id', 'm.mailbox_id'))
			->where($qb->expr()->eq('mb.account_id', $qb->createNamedParameter($mailAccountId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('m.message_id', $qb->createNamedParameter($rfcMessageIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('m.id', 'ASC');
		return $qb;
	}//end copiesQuery()

	/**
	 * The query for the Mail message stored in one mailbox under one IMAP uid.
	 *
	 * @param int $mailboxId The mailbox id.
	 * @param int $uid       The IMAP uid.
	 *
	 * @return IQueryBuilder The query, selecting `id`.
	 */
	private function messageRowQuery(int $mailboxId, int $uid): IQueryBuilder {
		$qb = $this->mail->db->getQueryBuilder();
		$qb->select('id')
			->from('mail_messages')
			->where($qb->expr()->eq('mailbox_id', $qb->createNamedParameter($mailboxId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('uid', $qb->createNamedParameter($uid, IQueryBuilder::PARAM_INT)));
		return $qb;
	}//end messageRowQuery()

	/**
	 * The unique key of a link: one row per object, message and uid.
	 *
	 * @param EmailLink $link The link.
	 *
	 * @return string The key.
	 */
	private function linkKey(EmailLink $link): string {
		return $link->getObjectUuid() . '|' . (int) $link->getMailMessageId() . '|' . (string) $link->getMailMessageUid();
	}//end linkKey()

	/**
	 * The unique key the link would have once pointed at the copy.
	 *
	 * @param EmailLink                    $link The link.
	 * @param array{id: int, uid: string} $copy The stored copy.
	 *
	 * @return string The key.
	 */
	private function keyOf(EmailLink $link, array $copy): string {
		return $link->getObjectUuid() . '|' . $copy['id'] . '|' . $copy['uid'];
	}//end keyOf()
}//end class
