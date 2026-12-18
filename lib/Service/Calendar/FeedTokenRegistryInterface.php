<?php

/**
 * FeedTokenRegistryInterface: Lists, resolves, records the use of and revokes calendar feed tokens.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calendar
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

namespace OCA\OpenRegister\Service\Calendar;

use OCA\OpenRegister\Db\CalendarFeedToken;

/**
 * Lists, resolves, records the use of and revokes calendar feed tokens.
 *
 * One role of CalendarFeedTokenServiceInterface: a caller that needs only this role types against it.
 */
interface FeedTokenRegistryInterface {
	/**
	 * Every token one principal owns.
	 *
	 * @param string $userId The principal whose tokens to list.
	 *
	 * @return array<int, array<string, mixed>> The serialised tokens, with their URLs.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function listForUser(string $userId): array;

	/**
	 * Note that a client read the feed, so a holder can see a dead subscription.
	 *
	 * A failure here never fails the read: the feed is the product, the
	 * timestamp is a convenience.
	 *
	 * @param CalendarFeedToken $token The token that was read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function noteRead(CalendarFeedToken $token): void;

	/**
	 * Resolve a token that may still answer, or null.
	 *
	 * Returns null for unknown, revoked and expired alike, so the caller's
	 * uniform 404 is not an enumeration oracle.
	 *
	 * @param string $token The opaque token.
	 *
	 * @return CalendarFeedToken|null The live token, or null.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function resolve(string $token): ?CalendarFeedToken;

	/**
	 * Revoke a token the calling principal owns.
	 *
	 * @param int $id The token row id.
	 * @param string $userId The principal asking, compared against the row's owner.
	 *
	 * @return bool True when a token was revoked, false when there was none to revoke.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function revoke(int $id, string $userId): bool;
}//end interface
