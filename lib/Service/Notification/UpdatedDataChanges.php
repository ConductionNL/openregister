<?php

/**
 * OpenRegister UpdatedDataChanges
 *
 * The fields one update changed, small enough to travel in a deferred
 * notification entry beside the pre-update snapshot, so the background job
 * rebuilds the data AS THAT UPDATE LEFT IT instead of reading the object as
 * it is when the job runs. Without it, every update queued before a later one
 * compared its own old snapshot with the later state, and a rule on a field
 * the later update changed fired once per queued update.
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

namespace OCA\OpenRegister\Service\Notification;

/**
 * Builds and applies the change set of one update.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
 */
final class UpdatedDataChanges {

	/**
	 * The change set from the data before to the data after one update.
	 *
	 * @param array<string, mixed> $oldData The data before the update.
	 * @param array<string, mixed> $newData The data after the update.
	 *
	 * @return array{set: array<string, mixed>, unset: list<string>} The fields given a new value, and the fields removed.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	public static function between(array $oldData, array $newData): array {
		return ['set' => self::setFields(oldData: $oldData, newData: $newData), 'unset' => self::unsetFields(oldData: $oldData, newData: $newData)];
	}//end between()

	/**
	 * The fields the update added or gave a different value.
	 *
	 * @param array<string, mixed> $oldData The data before the update.
	 * @param array<string, mixed> $newData The data after the update.
	 *
	 * @return array<string, mixed> The fields with their new values.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function setFields(array $oldData, array $newData): array {
		$set = [];
		foreach ($newData as $field => $value) {
			if (array_key_exists($field, $oldData) === false || $oldData[$field] !== $value) {
				$set[$field] = $value;
			}
		}

		return $set;
	}//end setFields()

	/**
	 * The fields the update removed.
	 *
	 * @param array<string, mixed> $oldData The data before the update.
	 * @param array<string, mixed> $newData The data after the update.
	 *
	 * @return list<string> The removed field names.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function unsetFields(array $oldData, array $newData): array {
		$unset = [];
		foreach (array_keys($oldData) as $field) {
			if (array_key_exists($field, $newData) === false) {
				$unset[] = (string)$field;
			}
		}

		return $unset;
	}//end unsetFields()

	/**
	 * The data after the update, from the data before it and its change set.
	 *
	 * @param array<string, mixed> $oldData The data before the update.
	 * @param mixed                $changes The change set as the entry carries it.
	 *
	 * @return array<string, mixed>|null The data after the update, or null when the change set is not one.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	public static function applyTo(array $oldData, mixed $changes): ?array {
		if (self::isChangeSet(changes: $changes) === false) {
			return null;
		}

		$newData = $oldData;
		foreach ($changes['unset'] as $field) {
			unset($newData[$field]);
		}

		foreach ($changes['set'] as $field => $value) {
			$newData[$field] = $value;
		}

		return $newData;
	}//end applyTo()

	/**
	 * Whether a value is a change set: an array with a `set` map and an `unset` list.
	 *
	 * @param mixed $changes The change set as the entry carries it.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function isChangeSet(mixed $changes): bool {
		return is_array($changes) === true && is_array($changes['set'] ?? null) === true && is_array($changes['unset'] ?? null) === true;
	}//end isChangeSet()
}//end class
