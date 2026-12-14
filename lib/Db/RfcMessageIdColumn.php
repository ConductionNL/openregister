<?php

/**
 * The `Message-ID` as the email-link column holds it.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-email/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Decides which `Message-ID` the `rfc_message_id` column of an email link stores.
 *
 * A pure function over its argument; every writer of the column (the link
 * service, the mail service, the outbound writer and the backfill) reaches the
 * same answer through it.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
final class RfcMessageIdColumn {

	/**
	 * The longest `Message-ID` the column holds.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 255;

	/**
	 * A `Message-ID` as the column holds it: null when it does not fit.
	 *
	 * A longer id is rare and legal. Truncated, it could equal another message's
	 * id, and a reply would thread onto the wrong object; absent, the reply is
	 * `unthreaded` and a person sees it.
	 *
	 * @param string|null $messageId The id.
	 *
	 * @return string|null The id to store.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public static function storable(string|null $messageId): string|null {
		if ($messageId === null || $messageId === '' || strlen($messageId) > self::MAX_LENGTH) {
			return null;
		}

		return $messageId;
	}//end storable()
}//end class
