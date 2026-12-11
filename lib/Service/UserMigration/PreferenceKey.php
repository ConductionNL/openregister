<?php

/**
 * OpenRegister PreferenceKey
 *
 * Whether a user-value key is one of a user's own notification preferences.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

/**
 * Recognises the user-value keys of a user's own notification preferences.
 *
 * A class of static functions and nothing else (split out of
 * PersonalStateReader so the migrator reaches it without static access to a
 * reader with collaborators).
 *
 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.2
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */
final class PreferenceKey {

	/**
	 * The user-value key prefixes of a user's own notification preferences:
	 * the global value and the value pinned to a scope. Group defaults are the
	 * group's, stored in app config, and never part of a user's export.
	 *
	 * @var list<string>
	 */
	public const PREFIXES = ['notification_pref/', 'notif_pref_s/'];

	/**
	 * The longest user-value key Nextcloud stores.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 64;

	/**
	 * Whether a user-value key is one of a user's own notification preferences.
	 *
	 * @param string $key The key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.2
	 */
	public static function matches(string $key): bool {
		if (strlen($key) > self::MAX_LENGTH) {
			return false;
		}

		foreach (self::PREFIXES as $prefix) {
			if (strlen($key) > strlen($prefix) && str_starts_with($key, $prefix) === true) {
				return true;
			}
		}

		return false;
	}//end matches()
}//end class
