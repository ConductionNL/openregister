<?php

/**
 * The email link queries per Mail account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\EmailLink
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

namespace OCA\OpenRegister\Db\EmailLink;

use OCA\OpenRegister\Db\EmailLink;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads the links of one Mail account and points a link at another copy of its mail.
 *
 * Without the link table (deployments on the `_mail` metadata column) an
 * account has no links.
 *
 * @template-extends QBMapper<EmailLink>
 *
 * @spec openspec/specs/integration-email/spec.md
 */
class EmailLinkAccountQueries extends QBMapper {

	/**
	 * Whether the link table exists, once asked.
	 *
	 * @var boolean|null
	 */
	private ?bool $tableExists = null;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_email_links', entityClass: EmailLink::class);
	}//end __construct()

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
	 * Whether the link table is present in this deployment.
	 *
	 * @return bool True when it is.
	 */
	private function tableExists(): bool {
		if ($this->tableExists === null) {
			try {
				$this->tableExists = $this->db->tableExists($this->getTableName());
			} catch (Throwable) {
				$this->tableExists = false;
			}
		}

		return $this->tableExists;
	}//end tableExists()
}//end class
