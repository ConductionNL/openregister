<?php

/**
 * EmailLinkMessageIdsInterface: one role of EmailLinkMapperInterface.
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

/**
 * The RFC Message-ID of email links: which objects a message links to, and backfilling missing ids.
 *
 * Implemented by {@see \OCA\OpenRegister\Db\EmailLinkMessageIds}; no longer part of the mapper interface.
 */
interface EmailLinkMessageIdsInterface {

	/**
	 * The object uuids linked to a mail, by its RFC `Message-ID`.
	 *
	 * @param string $rfcMessageId The `Message-ID`, with its angle brackets.
	 *
	 * @return string[] The object uuids, each once.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function objectUuidsByRfcMessageId(string $rfcMessageId): array;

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
	public function findWithoutRfcMessageId(int $afterId, int $limit): array;

	/**
	 * Record the RFC `Message-ID` of one link that has none yet.
	 *
	 * @param int    $linkId       The link id.
	 * @param string $rfcMessageId The `Message-ID`, with its angle brackets.
	 *
	 * @return int The rows changed, 0 or 1.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function recordRfcMessageId(int $linkId, string $rfcMessageId): int;
}//end interface
