<?php

/**
 * CalendarFeedTokenServiceInterface: what callers outside the component use of CalendarFeedTokenService.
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

use OCA\OpenRegister\Kernel\Contracts\Processes\ProcessSettingKeysInterface;

/**
 * The calendar feed tokens the calendar feed endpoints mint, resolve and revoke.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own.
 *
 * It is the union of FeedTokenMintingInterface (mint a feed token) and FeedTokenRegistryInterface (list,
 * resolve, note the use of and revoke feed tokens); the TTL constants stay here.
 */
interface CalendarFeedTokenServiceInterface extends FeedTokenMintingInterface, FeedTokenRegistryInterface {
	/**
	 * App config key: the lifetime, in seconds, of a token minted without one; 0 means no expiry.
	 *
	 * @var string
	 */
	public const DEFAULT_TTL_KEY = ProcessSettingKeysInterface::FEED_TOKEN_TTL_KEY;

	/**
	 * The lifetime of a token minted without one, when the app config does not set it: 365 days.
	 *
	 * @var int
	 */
	public const DEFAULT_TTL_SECONDS = ProcessSettingKeysInterface::FEED_TOKEN_TTL_SECONDS;
}//end interface
