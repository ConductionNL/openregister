<?php

/**
 * Mapper for email link entities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Class EmailLinkMapper
 *
 * @template-extends QBMapper<EmailLink>
 */
class EmailLinkMapper extends QBMapper implements EmailLinkMapperInterface {

	use ObjectKeyLinkTrait;
	use DeleteLinksByObjectUuidTrait;
	use CountLinksByObjectUuidTrait;

	/**
	 * Cache for tableExists() result. The schema doesn't change at
	 * runtime so we can memoise the check.
	 *
	 * @var boolean|null
	 */
	private ?bool $tableExistsCache = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_email_links', entityClass: EmailLink::class);
	}//end __construct()

	/**
	 * Whether the underlying link table is present in this deployment.
	 *
	 * Migration `Version1Date20260326100001` drops this table on systems
	 * that have moved to the `_mail` metadata column architecture.
	 * Methods on this mapper short-circuit (returning empty / 0 / null)
	 * when the table is missing, so callers don't have to wrap every
	 * lookup in a try/catch.
	 *
	 * @return bool True when the link table exists in this deployment.
	 */
	public function tableExists(): bool {
		if ($this->tableExistsCache !== null) {
			return $this->tableExistsCache;
		}

		try {
			$this->tableExistsCache = $this->db->tableExists($this->getTableName());
		} catch (\Throwable $e) {
			$this->tableExistsCache = false;
		}

		return $this->tableExistsCache;
	}//end tableExists()

	/**
	 * Find a single email link by primary id.
	 *
	 * QBMapper exposes `find()` only via `@method` docblock; concrete mappers
	 * add it themselves when needed. Wraps the inherited protected
	 * `findEntity()` so callers get a typed 404 path
	 * (`DoesNotExistException`) for unknown ids.
	 *
	 * @param int $id The email link row id.
	 *
	 * @return EmailLink The matching row.
	 *
	 * @throws DoesNotExistException When $id does not resolve.
	 */
	public function find(int $id): EmailLink {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find email links by object UUID.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param int|null $limit Maximum results.
	 * @param int|null $offset Results offset.
	 *
	 * @return EmailLink[] Array of email links.
	 */
	public function findByObjectUuid(string $objectUuid, ?int $limit = null, ?int $offset = null): array {
		return $this->findByObject(objectUuid: $objectUuid, query: new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset));
	}//end findByObjectUuid()

	/**
	 * One page of an object's email links, newest mail first.
	 *
	 * @param string    $objectUuid The object UUID.
	 * @param ListQuery $query      The page; unbounded for every link.
	 *
	 * @return EmailLink[] Array of email links.
	 *
	 * @spec exclude ADR-011 ListQuery variant of findByObjectUuid(), no capability of its own
	 */
	public function findByObject(string $objectUuid, ListQuery $query): array {
		// Note: tableExists() short-circuits removed — Doctrine's schema
		// cache can lag manual CREATE TABLE statements (e.g. sandboxes
		// that recreated the table outside the migration framework).
		// The query below catches a real "table missing" via the
		// try/catch wrapper at the call site (provider).
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->orderBy('mail_date', 'DESC');

		(new QueryPage(limit: $query->limitOrNull(), offset: $query->offset))->applyTo(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findByObject()

	/**
	 * Links from a Mail message that carry no RFC `Message-ID` yet, by id ascending after a cursor.
	 *
	 * @param int $afterId The last id of the previous page; 0 for the first.
	 * @param int $limit   The page size.
	 *
	 * @return EmailLink[] The links.
	 *
	 * @spec openspec/changes/reply-threading-by-headers/specs/integration-email/spec.md
	 */
	public function findWithoutRfcMessageId(int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNull('rfc_message_id'))
			->andWhere($qb->expr()->gt('mail_message_id', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end findWithoutRfcMessageId()

	/**
	 * Record the RFC `Message-ID` of one link that has none yet.
	 *
	 * The `IS NULL` guard keeps a value written since the page was read.
	 *
	 * @param int    $linkId       The link id.
	 * @param string $rfcMessageId The `Message-ID`, with its angle brackets.
	 *
	 * @return int The rows changed, 0 or 1.
	 *
	 * @spec openspec/changes/reply-threading-by-headers/specs/integration-email/spec.md
	 */
	public function recordRfcMessageId(int $linkId, string $rfcMessageId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('rfc_message_id', $qb->createNamedParameter($rfcMessageId))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('rfc_message_id'));

		return $qb->executeStatement();
	}//end recordRfcMessageId()

	/**
	 * The links to a stored message of one Mail account; outbound links without a local message id are left out.
	 *
	 * @param int $mailAccountId The Mail account id.
	 *
	 * @return EmailLink[] The links, by id.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function findByMailAccount(int $mailAccountId): array {
		if ($this->tableExists() === false) {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('mail_account_id', $qb->createNamedParameter($mailAccountId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('mail_message_id', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByMailAccount()

	/**
	 * Point one link at another local copy of its mail.
	 *
	 * @param int    $linkId         The link id.
	 * @param int    $mailMessageId  The copy's Mail message id.
	 * @param string $mailMessageUid The copy's IMAP uid.
	 *
	 * @return int The rows changed, 0 or 1.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function repointToMessage(int $linkId, int $mailMessageId, string $mailMessageUid): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('mail_message_id', $qb->createNamedParameter($mailMessageId, IQueryBuilder::PARAM_INT))
			->set('mail_message_uid', $qb->createNamedParameter($mailMessageUid))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)));

		return $qb->executeStatement();
	}//end repointToMessage()

	/**
	 * Find email links by sender address.
	 *
	 * @param string $sender The sender email address.
	 *
	 * @return EmailLink[] Array of email links.
	 */
	public function findBySender(string $sender): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('sender', $qb->createNamedParameter($sender)))
			->orderBy('mail_date', 'DESC');

		return $this->findEntities(query: $qb);
	}//end findBySender()

	/**
	 * The object uuids linked to a mail, by its RFC `Message-ID`.
	 *
	 * @param string $rfcMessageId The `Message-ID`, with its angle brackets.
	 *
	 * @return string[] The object uuids, each once.
	 *
	 * @spec openspec/changes/reply-threading-by-headers/specs/integration-email/spec.md
	 */
	public function objectUuidsByRfcMessageId(string $rfcMessageId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct('object_uuid')
			->from($this->getTableName())
			->where($qb->expr()->eq('rfc_message_id', $qb->createNamedParameter($rfcMessageId)));

		$result = $qb->executeQuery();
		$uuids = $result->fetchAll(\PDO::FETCH_COLUMN);
		$result->closeCursor();

		return array_map('strval', $uuids);
	}//end objectUuidsByRfcMessageId()

	/**
	 * Find a specific email link by object UUID and mail message ID.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param int $mailMessageId The mail message ID.
	 *
	 * @return EmailLink|null The link or null if not found.
	 */
	public function findByObjectAndMessage(string $objectUuid, int $mailMessageId): ?EmailLink {
		$link = $this->findObjectLink(objectUuid: $objectUuid, key: new LinkColumn(name: 'mail_message_id', value: $mailMessageId));
		if ($link instanceof EmailLink) {
			return $link;
		}

		return null;
	}//end findByObjectAndMessage()

	/**
	 * Find a specific email link by the full composite tuple.
	 *
	 * Mirrors the unique constraint added in
	 * `Version1Date20260525100000`. Returns the row matching all four
	 * coordinates (UUID + accountId + messageId + messageUid) so the
	 * Tier-2 upsert in `EmailLinkService::linkEmail()` is idempotent
	 * across re-syncs where Mail bumps the UID for the same message.
	 *
	 * @param string         $objectUuid The object UUID.
	 * @param MailMessageKey $message    The account, message id and message UID.
	 *
	 * @return EmailLink|null The link or null if not found.
	 */
	public function findByObjectAccountMessageUid(string $objectUuid, MailMessageKey $message): ?EmailLink {
		$qb = $this->objectAccountQuery(objectUuid: $objectUuid, mailAccountId: $message->mailAccountId);
		$this->matchMessageId(qb: $qb, mailMessageId: $message->mailMessageId);
		$this->matchMessageUid(qb: $qb, mailMessageUid: $message->mailMessageUid);

		return $this->findSingleOrNull(qb: $qb);
	}//end findByObjectAccountMessageUid()

	/**
	 * The links of one object to one mail account, before the message predicates.
	 *
	 * @param string $objectUuid    The object UUID.
	 * @param int    $mailAccountId The mail account ID.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function objectAccountQuery(string $objectUuid, int $mailAccountId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->andWhere(
				$qb->expr()->eq(
					'mail_account_id',
					$qb->createNamedParameter($mailAccountId, IQueryBuilder::PARAM_INT)
				)
			);

		return $qb;
	}//end objectAccountQuery()

	/**
	 * Match one mail message id.
	 *
	 * @param IQueryBuilder $qb            The query being built.
	 * @param int           $mailMessageId The mail message ID.
	 *
	 * @return void
	 */
	private function matchMessageId(IQueryBuilder $qb, int $mailMessageId): void {
		$qb->andWhere(
			$qb->expr()->eq(
				'mail_message_id',
				$qb->createNamedParameter($mailMessageId, IQueryBuilder::PARAM_INT)
			)
		);
	}//end matchMessageId()

	/**
	 * Match the message uid exactly, or require it to be unset when there is none.
	 *
	 * @param IQueryBuilder $qb             The query being built.
	 * @param string|null   $mailMessageUid The uid, or null to match rows without one.
	 *
	 * @return void
	 */
	private function matchMessageUid(IQueryBuilder $qb, string|null $mailMessageUid): void {
		if ($mailMessageUid === null) {
			$qb->andWhere($qb->expr()->isNull('mail_message_uid'));
			return;
		}

		$qb->andWhere(
			$qb->expr()->eq(
				'mail_message_uid',
				$qb->createNamedParameter($mailMessageUid)
			)
		);
	}//end matchMessageUid()

	/**
	 * The one link a query finds, or null when it finds none or several.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return EmailLink|null The link.
	 */
	private function findSingleOrNull(IQueryBuilder $qb): EmailLink|null {
		try {
			return $this->findEntity(query: $qb);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		} catch (\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
			return null;
		}
	}//end findSingleOrNull()

	/**
	 * Delete a link by its primary key on a per-object basis.
	 *
	 * The object_uuid guard prevents a UI mistake (or a malicious
	 * client) from deleting a row that belongs to a different object.
	 *
	 * @param string $objectUuid The object UUID owning the link.
	 * @param int $linkId The link primary key.
	 *
	 * @return int Number of rows deleted (0 or 1).
	 */
	public function deleteByObjectAndId(string $objectUuid, int $linkId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)));

		return $qb->executeStatement();
	}//end deleteByObjectAndId()
}//end class
