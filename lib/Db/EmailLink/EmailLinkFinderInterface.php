<?php

/**
 * EmailLinkFinderInterface: one role of EmailLinkMapperInterface.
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
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\EmailLink;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\MailMessageKey;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Find single email links: by id, by sender, or by the message they link.
 *
 * A role of {@see \OCA\OpenRegister\Db\EmailLinkMapperInterface}, which extends it.
 */
interface EmailLinkFinderInterface {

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
	public function find(int $id): EmailLink;

	/**
	 * Find email links by sender address.
	 *
	 * @param string $sender The sender email address.
	 *
	 * @return EmailLink[] Array of email links.
	 */
	public function findBySender(string $sender): array;

	/**
	 * Find a specific email link by object UUID and mail message ID.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param int $mailMessageId The mail message ID.
	 *
	 * @return EmailLink|null The link or null if not found.
	 */
	public function findByObjectAndMessage(string $objectUuid, int $mailMessageId): ?EmailLink;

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
	public function findByObjectAccountMessageUid(string $objectUuid, MailMessageKey $message): ?EmailLink;
}//end interface
