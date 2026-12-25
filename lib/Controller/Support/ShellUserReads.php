<?php

/**
 * The app shell's boot reads about the signed-in user: preferences and, for administrators, setup status.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * The reads ShellBootReads carries that depend on who is signed in:
 * `walkthrough_preferences`, `user_preferences` and, for administrators
 * only, `setup_status`. Each answer is an initial-state key and its value;
 * a key left out means the app asks for it itself.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */
final class ShellUserReads {
	/**
	 * Constructor.
	 *
	 * @param IConfig           $config       User preference storage.
	 * @param IGroupManager     $groupManager Admin check.
	 * @param SetupStatusReader $setupStatus  The setup status document.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IGroupManager $groupManager,
		private readonly SetupStatusReader $setupStatus,
	) {
	}//end __construct()

	/**
	 * The preference keys for the signed-in user, in the order the page carries them.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array<string, mixed> Initial-state key to value.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function preferences(IUser $user): array {
		$entries = ['walkthrough_preferences' => $this->walkthroughPreferences(user: $user)];

		$userPreferences = $this->userPreferences(user: $user);
		if ($userPreferences !== null) {
			$entries['user_preferences'] = $userPreferences;
		}

		return $entries;
	}//end preferences()

	/**
	 * The administrator-only keys: `setup_status` for an administrator, nothing for anyone else.
	 *
	 * The setup endpoint is admin-only; it is read here in-process, past its
	 * middleware, so for anyone else the key is left out and the shell asks
	 * the endpoint as before.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array<string, mixed> Initial-state key to value.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function adminEntries(IUser $user): array {
		if ($this->groupManager->isAdmin($user->getUID()) === false) {
			return [];
		}

		return ['setup_status' => $this->setupStatus->read()];
	}//end adminEntries()

	/**
	 * Every preference the reader keeps in this app, as
	 * `{ values: { <stored key>: <stored value> } }` (the stored key without
	 * its `pref_` prefix, as PreferencesUserValues stores it).
	 * nextcloud-vue's useUserPreferences answers `GET /api/preferences/{key}`
	 * from it, a key absent meaning never set, so a list page no longer asks
	 * for its column layout on every load. Values past
	 * ShellBootReads::PREFERENCES_MAX_BYTES give null: the app then asks for
	 * each preference as before.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{values: object}|null The carried preferences, or null past the cap.
	 *
	 * @spec openspec/changes/user-preferences-in-the-page/specs/apphost-boilerplate/spec.md#requirement-an-app-page-carries-the-readers-preferences
	 */
	private function userPreferences(IUser $user): array|null {
		$values = $this->storedPreferences(uid: $user->getUID());
		if (strlen(implode('', $values)) > ShellBootReads::PREFERENCES_MAX_BYTES) {
			return null;
		}

		return ['values' => (object) $values];
	}//end userPreferences()

	/**
	 * The user's set preferences, keyed without the `pref_` prefix; empty values left out.
	 *
	 * @param string $uid The user id.
	 *
	 * @return array<string, string>
	 */
	private function storedPreferences(string $uid): array {
		$values = [];
		foreach ($this->config->getUserKeys(userId: $uid, appName: AppIdentity::APP_ID) as $key) {
			if (self::isPreferenceKey(key: $key) === false) {
				continue;
			}

			$value = $this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $key, default: '');
			if ($value !== '') {
				$values[substr($key, offset: 5)] = $value;
			}
		}

		return $values;
	}//end storedPreferences()

	/**
	 * Whether a stored key names a preference: `pref_` and a name.
	 *
	 * @param string $key The stored key.
	 *
	 * @return bool
	 */
	private static function isPreferenceKey(string $key): bool {
		return str_starts_with($key, 'pref_') === true && $key !== 'pref_';
	}//end isPreferenceKey()

	/**
	 * The two values `GET /api/preferences/{key}` answers for the walkthrough:
	 * the last-seen version and the tour progress, each a string or null.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{seen: string|null, progress: string|null}
	 */
	private function walkthroughPreferences(IUser $user): array {
		$values = new PreferencesUserValues(config: $this->config, appName: AppIdentity::APP_ID);

		$read = static function (string $key) use ($values, $user): ?string {
			$slot = $values->slotFor(user: $user, key: $key);
			if ($slot instanceof PreferenceSlot) {
				return $values->read(slot: $slot);
			}

			return null;
		};

		return [
			'seen'     => $read(ShellBootReads::WALKTHROUGH_KEY),
			'progress' => $read(ShellBootReads::WALKTHROUGH_KEY . '-progress'),
		];
	}//end walkthroughPreferences()
}//end class
