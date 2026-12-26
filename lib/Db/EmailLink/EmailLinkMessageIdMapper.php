<?php

/**
 * The RFC `Message-ID` queries on the email link table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\EmailLink
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\EmailLink;

use OCA\OpenRegister\Db\EmailLink;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Pages, records and looks up email links by their RFC `Message-ID`.
 *
 * Split from EmailLinkMapper so the message-id backfill and the reverse
 * lookup depend on these three queries only.
 *
 * @spec openspec/specs/integration-email/spec.md
 *
 * @template-extends QBMapper<EmailLink>
 */
class EmailLinkMessageIdMapper extends QBMapper implements EmailLinkMessageIdsInterface {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_email_links', entityClass: EmailLink::class);
	}//end __construct()

	/**
	 * Links from a Mail message that carry no RFC `Message-ID` yet, by id ascending after a cursor.
	 *
	 * @param int $afterId The last id of the previous page; 0 for the first.
	 * @param int $limit   The page size.
	 *
	 * @return EmailLink[] The links.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	#[\Override]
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
	 * @spec openspec/specs/integration-email/spec.md
	 */
	#[\Override]
	public function recordRfcMessageId(int $linkId, string $rfcMessageId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('rfc_message_id', $qb->createNamedParameter($rfcMessageId))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($linkId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('rfc_message_id'));

		return $qb->executeStatement();
	}//end recordRfcMessageId()

	/**
	 * The object uuids linked to a mail, by its RFC `Message-ID`.
	 *
	 * @param string $rfcMessageId The `Message-ID`, with its angle brackets.
	 *
	 * @return string[] The object uuids, each once.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	#[\Override]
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
}//end class
