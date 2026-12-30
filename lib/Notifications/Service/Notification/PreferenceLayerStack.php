<?php

/**
 * OpenRegister PreferenceLayerStack
 *
 * Stacks the group and user layers of a notification preference on top of
 * the schema default: the first value a party has at the narrowest scope wins
 * within that party, and the record of every layer that decided is kept so a
 * screen can say why someone is or is not told something.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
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

use OCA\OpenRegister\Kernel\Contracts\NotificationPreferencesInterface;
use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;

/**
 * Applies the group default and the user's own value over the schema default.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */
final class PreferenceLayerStack {

	/**
	 * Constructor.
	 *
	 * @param NotificationPreferencesInterface                    $store  Reads the stored group defaults and user overrides.
	 * @param array{userId: string, groupIds: array<int, string>} $reader The user and their group ids, in order.
	 */
	public function __construct(
		private readonly NotificationPreferencesInterface $store,
		private readonly array $reader,
	) {
	}//end __construct()

	/**
	 * The effective preference: the schema default, then the first group
	 * default found, then the user's own value, each applied when present.
	 *
	 * @param PreferenceLookup $lookup What is looked up, in which scopes and channels.
	 * @param array<string, mixed> $base The schema-default layer.
	 *
	 * @return array<string, mixed> The winning preference with its `layers` record.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function stack(PreferenceLookup $lookup, array $base): array {
		$group = $this->firstGroupValue(lookup: $lookup, groupIds: $this->reader['groupIds']);

		return $this->stackLayers(lookup: $lookup, layers: [$base, $group, $this->ownValue(lookup: $lookup, userId: $this->reader['userId'])]);
	}//end stack()

	/**
	 * The user's own value, which always wins when it is there.
	 *
	 * @param PreferenceLookup $lookup The preference being resolved.
	 * @param string $userId The user UID.
	 *
	 * @return array<string, mixed>|null The found value tagged `user-override`, or null.
	 */
	private function ownValue(PreferenceLookup $lookup, string $userId): ?array {
		$own = $this->firstScopedValue(
			lookup: $lookup,
			read: fn (?string $scope): ?array => $this->store->overrideAt(
				userId: $userId,
				address: new PreferenceAddress(schemaSlug: $lookup->schemaSlug, notificationKey: $lookup->notificationKey, scope: $scope)
			)
		);
		if ($own !== null) {
			$own['layer'] = 'user-override';
		}

		return $own;
	}//end ownValue()
	/**
	 * Lay each found value over the schema default, in order, recording every layer.
	 *
	 * @param PreferenceLookup $lookup The preference being resolved.
	 * @param array<int, array<string, mixed>|null> $layers The schema default, then the group value, then the user's own; null where absent.
	 *
	 * @return array<string, mixed> The effective preference with its `layers`.
	 */
	private function stackLayers(PreferenceLookup $lookup, array $layers): array {
		$winner = array_shift($layers);
		$found = $layers;
		$layers = [self::layerRecord(winner: $winner, found: ['layer' => 'schema-default', 'scope' => 'global'])];
		foreach ($found as $value) {
			if ($value !== null) {
				$winner = $lookup->applyLayer(base: $winner, found: $value);
				$layers[] = self::layerRecord(winner: $winner, found: $value);
			}
		}

		$winner['layers'] = $layers;

		return $winner;
	}//end stackLayers()
	/**
	 * The entry a layer leaves in the resolution's `layers` trail.
	 *
	 * @param array<string, mixed> $winner The answer after this layer.
	 * @param array<string, mixed> $found The layer's name, scope and, for a group, its id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private static function layerRecord(array $winner, array $found): array {
		$record = ['layer' => $found['layer']];
		if (isset($found['group']) === true) {
			$record['group'] = $found['group'];
		}

		return $record + [
			'scope' => $found['scope'],
			'enabled' => $winner['enabled'],
			'channels' => $winner['channels'],
		];
	}//end layerRecord()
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
	 * @param PreferenceLookup $lookup The kind, scopes and channels.
	 * @param array $groupIds The user's group ids, in group-manager order.
	 *
	 * @return array{value: array<string, mixed>, scope: string, layer: string, group: string}|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	private function firstGroupValue(PreferenceLookup $lookup, array $groupIds): ?array {
		$groups = array_map('strval', array_values($groupIds));
		$scopes = array_map('strval', array_values($lookup->scopes));

		// Every candidate scope, narrowest first, then the global one (null).
		foreach ([...$scopes, null] as $scope) {
			foreach ($groups as $group) {
				$value = $this->groupDefaultReader(lookup: $lookup, groupId: $group)($scope);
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
	 * @param PreferenceLookup $lookup The preference being resolved.
	 * @param string $groupId The group.
	 *
	 * @return \Closure(?string): ?array The reader.
	 */
	private function groupDefaultReader(PreferenceLookup $lookup, string $groupId): \Closure {
		return fn (?string $scope): ?array => $this->store->groupDefaultAt(
			groupId: $groupId,
			address: new PreferenceAddress(schemaSlug: $lookup->schemaSlug, notificationKey: $lookup->notificationKey, scope: $scope)
		);
	}//end groupDefaultReader()
	/**
	 * Find one party's value, trying each scope in order before the global one.
	 *
	 * @param PreferenceLookup $lookup The kind and its candidate scopes, narrowest first.
	 * @param \Closure $read Reads the party's value at a scope, or at null for the global one.
	 *
	 * @return array{value: array<string, mixed>, scope: string}|null The value and the scope it came from, or null.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	private function firstScopedValue(PreferenceLookup $lookup, \Closure $read): ?array {
		foreach ($lookup->scopes as $scope) {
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
