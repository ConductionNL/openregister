<?php

/**
 * Reads the group-default and user-override layers of one rule's preference.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\NotificationPreferencesInterface;
use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;

/**
 * Finds the first stored value for a rule, narrowest scope first, then the global one.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */
class PreferenceLayerReader {

	/**
	 * Constructor.
	 *
	 * @param NotificationPreferencesInterface $preferences Reads the stored group defaults and user overrides.
	 * @param PreferenceLookup $lookup The rule, its scopes and the channels it allows.
	 */
	public function __construct(
		private readonly NotificationPreferencesInterface $preferences,
		private readonly PreferenceLookup $lookup,
	) {
	}//end __construct()

	/**
	 * The user's own value, which always wins when it is there.
	 *
	 * @param string $userId The user UID.
	 *
	 * @return array<string, mixed>|null The found value tagged `user-override`, or null.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function ownValue(string $userId): ?array {
		$own = $this->firstScopedValue(
			read: fn (?string $scope): ?array => $this->preferences->overrideAt(
				userId: $userId,
				address: new PreferenceAddress(schemaSlug: $this->lookup->schemaSlug, notificationKey: $this->lookup->notificationKey, scope: $scope)
			)
		);
		if ($own !== null) {
			$own['layer'] = 'user-override';
		}

		return $own;
	}//end ownValue()

	/**
	 * The group default at the narrowest scope any of the user's groups holds.
	 *
	 * Several groups may hold a default for the same kind; the narrowest scope
	 * wins across all of them, and among equally scoped groups the first one
	 * the group manager returns does. So a schema-scoped default of a later
	 * group beats a global default of an earlier one (#3975 finding 4).
	 * Deliberately not "the strictest wins": a team default is a team's
	 * decision, not a vote.
	 *
	 * @param array $groupIds The user's group ids, in group-manager order.
	 *
	 * @return array{value: array<string, mixed>, scope: string, layer: string, group: string}|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	public function firstGroupValue(array $groupIds): ?array {
		$groups = array_map('strval', array_values($groupIds));
		$scopes = array_map('strval', array_values($this->lookup->scopes));

		// Every candidate scope, narrowest first, then the global one (null).
		foreach ([...$scopes, null] as $scope) {
			foreach ($groups as $group) {
				$value = $this->groupDefaultReader(groupId: $group)($scope);
				if ($value !== null) {
					return ['value' => $value, 'scope' => ($scope ?? 'global'), 'layer' => 'group-default', 'group' => $group];
				}
			}
		}

		return null;
	}//end firstGroupValue()

	/**
	 * Reads one group's default for the preference, per scope (null for global).
	 *
	 * @param string $groupId The group.
	 *
	 * @return \Closure(?string): ?array The reader.
	 */
	private function groupDefaultReader(string $groupId): \Closure {
		return fn (?string $scope): ?array => $this->preferences->groupDefaultAt(
			groupId: $groupId,
			address: new PreferenceAddress(schemaSlug: $this->lookup->schemaSlug, notificationKey: $this->lookup->notificationKey, scope: $scope)
		);
	}//end groupDefaultReader()

	/**
	 * Find one party's value, trying each scope in order before the global one.
	 *
	 * @param \Closure $read   Reads the party's value at a scope, or at null for the global one.
	 *
	 * @return array{value: array<string, mixed>, scope: string}|null The value and the scope it came from, or null.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	private function firstScopedValue(\Closure $read): ?array {
		foreach ($this->lookup->scopes as $scope) {
			$value = $read((string)$scope);
			if ($value !== null) {
				return ['value' => $value, 'scope' => (string)$scope];
			}
		}

		// No scoped value: the party's global one, and an absent one there is
		// the fall-through this whole design is built on.
		$value = $read(null);
		if ($value === null) {
			return null;
		}

		return ['value' => $value, 'scope' => 'global'];
	}//end firstScopedValue()
}//end class
