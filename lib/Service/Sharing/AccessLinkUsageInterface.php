<?php

/**
 * AccessLinkUsageInterface: checking and recording the use of an access link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\AccessLink;

/**
 * Check a link's password and record one use of it.
 */
interface AccessLinkUsageInterface {

	/**
	 * Whether the password presented opens this link.
	 *
	 * A link with no password opens without one. A link with a password never
	 * opens without it, and never on a wrong one.
	 *
	 * @param AccessLink $link The link.
	 * @param string|null $password The password presented, when one was.
	 *
	 * @return bool True when the holder may proceed.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function passwordAccepted(AccessLink $link, ?string $password): bool;

	/**
	 * Record one use of a link on the audit trail, and note it on the row.
	 *
	 * The actor is the link, never a user, so four uses of one link are four
	 * entries naming that link. The calling address rides along because a
	 * publication that turns out to have been wrong is reconstructed from
	 * where it was opened as much as from when.
	 *
	 * The row's own counters are a convenience and are updated after the audit
	 * entry: a failure to bump a counter must never lose the entry.
	 *
	 * @param AccessLink $link The link that acted.
	 * @param AccessLinkUse $use What it did, to which object, from which address, with what context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function recordUse(AccessLink $link, AccessLinkUse $use): void;
}//end interface
