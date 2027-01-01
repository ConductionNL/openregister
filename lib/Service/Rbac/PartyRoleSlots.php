<?php

/**
 * The slots a rule entry or an authorization block names.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Reads the party-role slot a rule entry, a rule list or a block names.
 *
 * Pure functions over the declaration: no state, no collaborator. Who
 * occupies a slot on an object is {@see PartyRoleSlotResolver::rolesHeldBy()}.
 *
 * FAIL CLOSED. A missing or malformed role value names no slot, so it can
 * never match an occupant.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
 */
final class PartyRoleSlots {

	/**
	 * The rule-entry key naming the slot.
	 *
	 * @var string
	 */
	public const ENTRY_KEY = 'partyRole';

	/**
	 * Keys of an authorization block that are settings, not rule lists.
	 *
	 * @var string[]
	 */
	private const NON_RULE_KEYS = ['scope', 'ownerGroup', 'roles', 'deny', 'public', 'matrix', 'onUndecidable'];

	/**
	 * The role a rule entry names as its slot, or null when it names none.
	 *
	 * Only an array entry whose `partyRole` is a non-blank string names a slot.
	 * A number, a list, null or a blank string is malformed and names nothing,
	 * so it can never match an occupant.
	 *
	 * @param mixed $entry One entry of an action's rule list.
	 *
	 * @return string|null The role, trimmed, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	public static function slotOf(mixed $entry): ?string {
		if (is_array($entry) === false || is_string($entry[self::ENTRY_KEY] ?? null) === false) {
			return null;
		}

		$role = trim($entry[self::ENTRY_KEY]);
		if ($role === '') {
			return null;
		}

		return $role;
	}//end slotOf()

	/**
	 * The entries of one rule list that name a slot.
	 *
	 * @param mixed $entries The action's rule list; anything but a list names none.
	 *
	 * @return array<int, array> The slot entries, in order.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	public static function slotEntriesOf(mixed $entries): array {
		if (is_array($entries) === false) {
			return [];
		}

		return array_values(array_filter($entries, static fn (mixed $entry): bool => self::slotOf(entry: $entry) !== null));
	}//end slotEntriesOf()

	/**
	 * Every slot a block names, keyed by the action whose rule list names it.
	 *
	 * @param mixed $block An authorization block, typically an object's own.
	 *
	 * @return array<string, array<int, string>> Action => the roles its rules name.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	public static function slotsNamedIn(mixed $block): array {
		if (is_array($block) === false) {
			return [];
		}

		$slots = [];
		foreach ($block as $action => $entries) {
			$roles = self::rolesNamedBy(action: $action, entries: $entries);
			if ($roles !== []) {
				$slots[$action] = $roles;
			}
		}

		return $slots;
	}//end slotsNamedIn()

	/**
	 * The distinct roles the slot entries of one action's rule list name; none for a key that is no action.
	 *
	 * @param mixed $action  The key of the authorization block.
	 * @param mixed $entries The action's rule list.
	 *
	 * @return array<int, string> The roles, distinct, in first-seen order.
	 */
	private static function rolesNamedBy(mixed $action, mixed $entries): array {
		if (self::isRuleAction(action: $action) === false) {
			return [];
		}

		$roles = array_map(static fn (array $entry): string => (string)self::slotOf(entry: $entry), self::slotEntriesOf(entries: $entries));

		return array_values(array_unique($roles));
	}//end rolesNamedBy()

	/**
	 * Whether a key of an authorization block is an action with rules, not a setting beside them.
	 *
	 * @param mixed $action The key.
	 *
	 * @return bool True for a string key outside the non-rule keys.
	 *
	 * @psalm-assert-if-true string $action
	 */
	private static function isRuleAction(mixed $action): bool {
		return is_string($action) === true && in_array($action, self::NON_RULE_KEYS, true) === false;
	}//end isRuleAction()
}//end class
