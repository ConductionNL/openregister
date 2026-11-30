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
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Repoints or removes the links of an account whose Mail message row is gone.
 *
 * A link names a local copy of a mail (Mail's message id); the RFC `Message-ID`
 * names the mail itself. When the copy is gone but another copy of the same
 * mail is still stored in the same account, the link moves to that copy, so
 * the object keeps a mail the user can open. Without one the link is removed.
 * Copies in other accounts are not used: a link belongs to one account, whose
 * ownership is what every read of it checks.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class EmailLinkReconciler {

	/**
	 * Ids per IN() list, below the 1000 some databases allow.
	 */
	private const CHUNK = 500;

	/**
	 * The Mail app's queries.
	 *
	 * @var MailTableQueries
	 */
	private readonly MailTableQueries $mail;

	/**
	 * Constructor.
	 *
	 * @param EmailLinkMapperInterface $links The email links.
	 * @param IDBConnection            $db    The database, for the Mail app's tables.
	 */
	public function __construct(
		private readonly EmailLinkMapperInterface $links,
		private readonly IDBConnection $db,
	) {
		$this->mail = new MailTableQueries(db: $db);
	}//end __construct()

	/**
	 * Reconcile every link of one Mail account.
	 *
	 * @param int $mailAccountId The Mail account id.
	 *
	 * @return array{kept: int, repointed: int, removed: int} What happened to the account's links.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function reconcileAccount(int $mailAccountId): array {
		$links = $this->links->findByMailAccount(mailAccountId: $mailAccountId);
		$stored = $this->storedMessageIds(links: $links);
		$gone = array_values(
			array_filter(
				$links,
				static fn (EmailLink $link): bool => isset($stored[(int) $link->getMailMessageId()]) === false
			)
		);
		$tally = ['kept' => (count($links) - count($gone)), 'repointed' => 0, 'removed' => 0];
		if ($gone === []) {
			return $tally;
		}

		$copies = $this->storedCopies(mailAccountId: $mailAccountId, links: $gone);
		$taken = array_fill_keys(array_map(fn (EmailLink $link): string => $this->linkKey(link: $link), $links), true);
		foreach ($gone as $link) {
			$copy = ($copies[(string) $link->getRfcMessageId()] ?? null);
			if ($copy !== null && isset($taken[$this->keyOf(link: $link, copy: $copy)]) === false) {
				$taken[$this->keyOf(link: $link, copy: $copy)] = true;
				$this->links->repointToMessage(linkId: (int) $link->getId(), mailMessageId: $copy['id'], mailMessageUid: $copy['uid']);
				$tally['repointed']++;
				continue;
			}

			$this->links->delete($link);
			$tally['removed']++;
		}

		return $tally;
	}//end reconcileAccount()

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
	 *
	 * @return array<string, array{id: int, uid: string}> The copy, per `Message-ID`.
	 */
	private function storedCopies(int $mailAccountId, array $links): array {
		$rfcIds = array_values(array_unique(array_filter(array_map(static fn (EmailLink $link): string => (string) $link->getRfcMessageId(), $links))));
		$copies = [];
		foreach (array_chunk($rfcIds, self::CHUNK) as $chunk) {
			foreach ($this->mail->rowsOf(qb: $this->copiesQuery(mailAccountId: $mailAccountId, rfcMessageIds: $chunk)) as $row) {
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
		$qb = $this->db->getQueryBuilder();
		$qb->select('m.id', 'm.uid', 'm.message_id')
			->from('mail_messages', 'm')
			->innerJoin('m', 'mail_mailboxes', 'mb', $qb->expr()->eq('mb.id', 'm.mailbox_id'))
			->where($qb->expr()->eq('mb.account_id', $qb->createNamedParameter($mailAccountId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('m.message_id', $qb->createNamedParameter($rfcMessageIds, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('m.id', 'ASC');
		return $qb;
	}//end copiesQuery()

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
