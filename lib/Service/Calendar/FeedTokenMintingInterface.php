<?php

/**
 * FeedTokenMintingInterface: Mints a calendar feed token for a user.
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
 * Mints a calendar feed token for a user.
 *
 * One role of CalendarFeedTokenServiceInterface: a caller that needs only this role types against it.
 */
interface FeedTokenMintingInterface {
	/**
	 * Mint a feed token for the calling principal.
	 *
	 * Minting is a write that establishes a durable read surface, so it is
	 * never anonymous, and a caller may only mint a feed for themselves. The
	 * principal is an argument rather than something this service reaches for,
	 * so the identity the token will carry is decided at the HTTP boundary and
	 * is visible there.
	 *
	 * The caller names what the token covers on an unsaved token: its scope
	 * type and scope id, and optionally a label.
	 *
	 * @param string            $userId     The principal the token will name.
	 * @param CalendarFeedToken $draft      The unsaved token: scopeType (`schema` or `view`), scopeId and label.
	 * @param int|null          $ttlSeconds Seconds until the token expires; null or less than one takes the configured default.
	 *
	 * @return array<string, mixed> The token row plus its subscribable URL.
	 *
	 * @throws \InvalidArgumentException When the scope is unusable or the caller is anonymous.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function mint(string $userId, CalendarFeedToken $draft, ?int $ttlSeconds=null): array;

	/**
	 * Mint a feed token for the principal the request names, as mint() does.
	 *
	 * @param FeedTokenMint $mint The principal, the unsaved token and its lifetime.
	 *
	 * @return array<string, mixed> The token row plus its subscribable URL.
	 *
	 * @throws \InvalidArgumentException When the scope is unusable or the caller is anonymous.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function mintToken(FeedTokenMint $mint): array;
}//end interface
