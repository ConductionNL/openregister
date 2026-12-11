<?php
/**
 * ProcessSettingKeysInterface: the app-setting keys and defaults Processes reads, for the settings screens above it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * The setting keys and defaults of Processes' party search, review policy and calendar feed.
 *
 * Literals, equal to the values the Processes classes carried before; those
 * classes define their own constants as these.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
interface ProcessSettingKeysInterface {

	/**
	 * The app-config key of the most parties a party search returns.
	 */
	public const PARTY_SEARCH_CAP_KEY = 'party_query_cap';

	/**
	 * The most parties a party search returns when the key is not set.
	 */
	public const PARTY_SEARCH_DEFAULT_CAP = 50;

	/**
	 * The file-settings key of the instance review default.
	 */
	public const REVIEW_POLICY_SETTINGS_KEY = 'anonymisationReview';

	/**
	 * The schema configuration annotation that declares a review policy.
	 */
	public const REVIEW_POLICY_ANNOTATION = 'x-openregister-review';

	/**
	 * The app-config key of a calendar feed token's lifetime.
	 */
	public const FEED_TOKEN_TTL_KEY = 'calendar_feed_token_ttl_seconds';

	/**
	 * A calendar feed token's lifetime when the key is not set: one year.
	 */
	public const FEED_TOKEN_TTL_SECONDS = 31536000;
}//end interface
