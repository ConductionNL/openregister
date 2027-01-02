<?php

/**
 * OpenRegister Example Set Nextcloud Settings
 *
 * The short, fixed list of settings Nextcloud itself ships that the set's own
 * file may write although no fleet app owns them: the first-run wizard and the
 * weather status location. firstrunwizard and weather_status ship no
 * example-set fragment, so without this list a set could not give a hosted
 * demo what a shell gave it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;

/**
 * Which Nextcloud-shipped app config keys and user preferences the set's own file may write.
 *
 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
 */
final class ExampleSetNextcloudSettings {

	/**
	 * App config keys, by app, with the type each is kept as.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const APP_CONFIG = [
		'firstrunwizard' => ['wizard_enabled' => 'bool'],
	];

	/**
	 * User preference keys, by app.
	 *
	 * @var array<string, list<string>>
	 */
	private const USER_PREFERENCES = [
		'core' => ['lang', 'locale'],
		'firstrunwizard' => ['show'],
		'weather_status' => ['mode', 'address', 'lat', 'lon', 'altitude'],
	];

	/**
	 * The type a listed app config key is kept as, or null when the key is not on the list.
	 *
	 * @param string $app The app.
	 * @param string $key The key.
	 *
	 * @return string|null `bool`, `int` or `string`; null when the set may not write it.
	 *
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public static function appConfigType(string $app, string $key): ?string {
		return (self::APP_CONFIG[$app][$key] ?? null);
	}//end appConfigType()

	/**
	 * Whether a user preference is on the list.
	 *
	 * @param string $app The app.
	 * @param string $key The key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public static function allowsPreference(string $app, string $key): bool {
		return in_array($key, (self::USER_PREFERENCES[$app] ?? []), true);
	}//end allowsPreference()

	/**
	 * The type of the listed app config key a declared entry names, when the fragment is the set's own file; else null.
	 *
	 * @param string               $fragmentApp The app that ships the fragment.
	 * @param array<string, mixed> $entry       The declared entry.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public static function appConfigTypeIn(string $fragmentApp, array $entry): ?string {
		if (self::namesAppAndKey(fragmentApp: $fragmentApp, entry: $entry) === false) {
			return null;
		}

		return self::appConfigType(app: $entry['app'], key: $entry['key']);
	}//end appConfigTypeIn()

	/**
	 * Whether a declared preference names a listed app and key, and the fragment is the set's own file.
	 *
	 * @param string               $fragmentApp The app that ships the fragment.
	 * @param array<string, mixed> $entry       The declared entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	public static function allowsPreferenceIn(string $fragmentApp, array $entry): bool {
		return self::namesAppAndKey(fragmentApp: $fragmentApp, entry: $entry) === true
			&& self::allowsPreference(app: $entry['app'], key: $entry['key']) === true;
	}//end allowsPreferenceIn()

	/**
	 * Whether the fragment is the set's own file and the entry names an app and a key as text.
	 *
	 * @param string               $fragmentApp The app that ships the fragment.
	 * @param array<string, mixed> $entry       The declared entry.
	 *
	 * @return bool
	 */
	private static function namesAppAndKey(string $fragmentApp, array $entry): bool {
		return $fragmentApp === AppIdentity::APP_ID && is_string($entry['app'] ?? null) === true && is_string($entry['key'] ?? null) === true;
	}//end namesAppAndKey()
}//end class
