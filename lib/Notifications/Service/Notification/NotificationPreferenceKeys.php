<?php

/**
 * The config keys notification preferences are stored under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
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

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;

/**
 * Derives the config key of a user override or a group default, split out of
 * {@see NotificationPreferenceService}.
 *
 * Every key fits Nextcloud's 64-character `configkey` column: a key that fits
 * is used as it is, a longer one is compressed to a stable key with a hash.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class NotificationPreferenceKeys {
	/**
	 * Prefix for every per-(schema, notification) override config key.
	 */
	private const KEY_PREFIX = 'notification_pref/';

	/**
	 * Prefix for a SCOPED preference, user or group.
	 *
	 * Distinct from {@see KEY_PREFIX} on purpose: every preference stored before
	 * scopes existed is a global one, and it keeps the key it has. A scoped
	 * value is a new key, so nothing needs migrating and an instance that never
	 * uses a scope stores nothing extra.
	 */
	private const SCOPED_KEY_PREFIX = 'notif_pref_s/';

	/**
	 * Prefix for a group default. App config, not user config: the value
	 * belongs to the group, not to whoever happened to set it.
	 */
	private const GROUP_KEY_PREFIX = 'notif_grp_pref/';

	/**
	 * Maximum length of a Nextcloud `oc_preferences.configkey` value.
	 */
	private const MAX_KEY_LENGTH = 64;


	/**
	 * Build the user-config key for a `(schemaSlug, notificationKey)` pair.
	 *
	 * Nextcloud's `oc_preferences.configkey` column is 64 chars. Most
	 * `(slug, key)` pairs fit comfortably, but long system-schema slugs
	 * (e.g. `openregister_configuration` + `configuration-changed` = 66 chars)
	 * overflow and make the underlying `getUserValue()` / `setUserValue()`
	 * throw "for key is too long (64)". When the natural key fits, it is
	 * returned unchanged (full backward compatibility for every stored
	 * preference); when it would overflow, it is deterministically compressed
	 * to a stable 64-char key so the same pair always maps to the same key.
	 *
	 * @param string $schemaSlug The owning schema's slug.
	 * @param string $notificationKey The notification annotation key.
	 *
	 * @return string The namespaced config key (<= 64 chars).
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	public function configKey(string $schemaSlug, string $notificationKey): string {
		return $this->compressedKey(prefix: self::KEY_PREFIX, tail: $schemaSlug . '/' . $notificationKey);
	}//end configKey()

	/**
	 * The config key for a scoped preference address.
	 *
	 * The scope is part of the key rather than part of the value, so an unset
	 * scope is an absent row and falls through to the global value with nothing
	 * to migrate — the same property that makes adding a schema free today.
	 *
	 * @param PreferenceAddress $address The schema slug, notification key and scope; a null scope reads as ''.
	 * @param string|null $groupId The group the default belongs to, or null for a user's own value.
	 *
	 * @return string The namespaced config key (<= 64 chars).
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	public function scopedKeyFor(PreferenceAddress $address, ?string $groupId = null): string {
		$prefix = self::SCOPED_KEY_PREFIX;
		$tail = (string)$address->scope . '/' . $address->schemaSlug . '/' . $address->notificationKey;
		if ($groupId !== null) {
			$prefix = self::GROUP_KEY_PREFIX;
			$tail = $groupId . '/' . $tail;
		}

		return $this->compressedKey(prefix: $prefix, tail: $tail);
	}//end scopedKeyFor()

	/**
	 * The prefix and tail as one config key of at most MAX_KEY_LENGTH characters.
	 *
	 * A key that fits is the plain concatenation. A longer one keeps a readable
	 * head and appends a stable hash of the whole tail, so the compression is
	 * deterministic and two distinct tails can never land on one row.
	 *
	 * @param string $prefix The key prefix.
	 * @param string $tail The part that identifies the value.
	 *
	 * @return string The config key.
	 */
	private function compressedKey(string $prefix, string $tail): string {
		$key = $prefix . $tail;
		if (strlen($key) <= self::MAX_KEY_LENGTH) {
			return $key;
		}

		$hash = substr(hash('sha256', $tail), 0, 16);
		$budget = (self::MAX_KEY_LENGTH - strlen($prefix) - 1 - strlen($hash));
		$readable = substr($tail, 0, max($budget, 0));

		return $prefix . $readable . '~' . $hash;
	}//end compressedKey()

	/**
	 * The key a group default for a preference address is stored under, global or scoped.
	 *
	 * @param string $groupId The group id.
	 * @param PreferenceAddress $address The schema slug, notification key and scope; a null scope is the group's global default.
	 *
	 * @return string The app-config key.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function groupKeyFor(string $groupId, PreferenceAddress $address): string {
		return $this->scopedKeyFor(address: $address->scopedOrGlobal(), groupId: $groupId);
	}//end groupKeyFor()

	/**
	 * The key a user's override is stored under: scoped when a scope is given.
	 *
	 * A global override keeps the key it had before scopes existed, so stored
	 * preferences need no migration.
	 *
	 * @param PreferenceAddress $address The schema slug, notification key and scope; a null scope is the global value.
	 *
	 * @return string The user config key.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	public function userKeyFor(PreferenceAddress $address): string {
		if ($address->scope !== null) {
			return $this->scopedKeyFor(address: $address);
		}

		return $this->configKey(schemaSlug: $address->schemaSlug, notificationKey: $address->notificationKey);
	}//end userKeyFor()
}//end class
