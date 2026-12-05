<?php

/**
 * OpenRegister AddedGrants
 *
 * The actions an authorization block edit gives to someone new.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/rights-administration-hardening/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

/**
 * Compares an authorization block before and after an edit, per action.
 *
 * An action is granted by the edit when its rule list holds an entry (a group
 * id, or a rule object compared as canonical JSON) more often than before.
 * Only additions count: a save that leaves a rule as it was, or removes from
 * it, grants nothing, so a manager may still edit a schema whose block already
 * names rights they do not hold. Reordering a list grants nothing.
 *
 * Action keys whose value is a list are compared as they are. A role matrix
 * (`roles`: role name to groups) grants the actions its role definitions name,
 * so with the definitions given each assigned group counts as an entry of every
 * action of its role; adding a group to a role grants that role's actions.
 *
 * @spec openspec/changes/rights-administration-hardening/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */
final class AddedGrants {

	/**
	 * The actions the edit gives to an entry that did not have them.
	 *
	 * @param mixed $old         The stored block (array, JSON text or null).
	 * @param mixed $new         The block as sent (array, JSON text or null).
	 * @param array $definitions The role definitions (`[{name, actions}]`) the block's `roles` resolve against.
	 *
	 * @return array<int, string> The granted actions, each once, in the order of the new block.
	 *
	 * @spec openspec/changes/rights-administration-hardening/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function between(mixed $old, mixed $new, array $definitions=[]): array {
		$before = $this->rules(block: $old, definitions: $definitions);
		$granted = [];
		foreach ($this->rules(block: $new, definitions: $definitions) as $action => $entries) {
			$had = array_count_values($before[$action] ?? []);
			foreach (array_count_values($entries) as $entry => $count) {
				if ($count > ($had[$entry] ?? 0)) {
					$granted[] = (string)$action;
					break;
				}
			}
		}

		return $granted;
	}//end between()

	/**
	 * Each list-valued action of a block, its entries as canonical text.
	 *
	 * @param mixed $block       The block (array, JSON text or null).
	 * @param array $definitions The role definitions the block's `roles` resolve against.
	 *
	 * @return array<string, array<int, string>> The entries per action.
	 */
	private function rules(mixed $block, array $definitions=[]): array {
		if (is_string($block) === true) {
			$block = json_decode($block, true);
		}

		if (is_array($block) === false) {
			return [];
		}

		$rules = [];
		foreach ($block as $action => $entries) {
			if (is_string($action) === false || is_array($entries) === false || array_is_list($entries) === false) {
				continue;
			}

			$rules[$action] = array_map(fn (mixed $entry): string => $this->canonical(value: $entry), $entries);
		}

		foreach ($this->roleEntries(block: $block, definitions: $definitions) as $action => $entries) {
			$rules[$action] = array_merge(($rules[$action] ?? []), $entries);
		}

		return $rules;
	}//end rules()

	/**
	 * The actions each role definition gains between two definition lists.
	 *
	 * A role that is new, or that names an action it did not name before,
	 * grants that action to every group the role is assigned to.
	 *
	 * @param mixed $old The stored definitions (`[{name, actions}]`, or null).
	 * @param mixed $new The definitions as sent.
	 *
	 * @return array<string, array<int, string>> Per role name, the actions it gained.
	 *
	 * @spec openspec/changes/rights-administration-hardening/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function roleActionsAdded(mixed $old, mixed $new): array {
		$before = $this->roleActions(definitions: $old);
		$added  = [];
		foreach ($this->roleActions(definitions: $new) as $role => $actions) {
			$gained = array_values(array_diff($actions, ($before[$role] ?? [])));
			if ($gained !== []) {
				$added[$role] = $gained;
			}
		}

		return $added;
	}//end roleActionsAdded()

	/**
	 * Each role's actions, by role name.
	 *
	 * @param mixed $definitions The definitions (`[{name, actions}]`, or null).
	 *
	 * @return array<string, array<int, string>> The actions per role.
	 */
	private function roleActions(mixed $definitions): array {
		$actions = [];
		if (is_array($definitions) === false) {
			return [];
		}

		foreach ($definitions as $definition) {
			if (is_array($definition) === false) {
				continue;
			}

			$name = ($definition['name'] ?? null);
			if (is_string($name) === false || $name === '') {
				continue;
			}

			$actions[$name] = array_values(array_unique(array_filter((array)($definition['actions'] ?? []), 'is_string')));
		}

		return $actions;
	}//end roleActions()

	/**
	 * The role matrix of a block as action entries: every assigned group under each action of its role.
	 *
	 * @param mixed $block       The block (array after decoding, or anything else).
	 * @param array $definitions The role definitions.
	 *
	 * @return array<string, array<int, string>> The entries per action.
	 */
	private function roleEntries(mixed $block, array $definitions): array {
		if (is_string($block) === true) {
			$block = json_decode($block, true);
		}

		if (is_array($block) === false || is_array($block['roles'] ?? null) === false || $definitions === []) {
			return [];
		}

		$actions = $this->roleActions(definitions: $definitions);
		$entries = [];
		foreach ($block['roles'] as $role => $groups) {
			if (is_string($role) === true && is_array($groups) === true) {
				$entries = $this->withRoleGroups(entries: $entries, actions: ($actions[$role] ?? []), groups: $groups);
			}
		}

		return $entries;
	}//end roleEntries()

	/**
	 * Add one role's groups as entries of each of its actions.
	 *
	 * @param array<string, array<int, string>> $entries The entries so far.
	 * @param array<int, string>                $actions The role's actions.
	 * @param array<int, mixed>                 $groups  The groups assigned the role.
	 *
	 * @return array<string, array<int, string>> The entries.
	 */
	private function withRoleGroups(array $entries, array $actions, array $groups): array {
		foreach ($actions as $action) {
			foreach ($groups as $group) {
				$entries[$action][] = $this->canonical(value: $group);
			}
		}

		return $entries;
	}//end withRoleGroups()

	/**
	 * One entry as text that does not depend on key order.
	 *
	 * @param mixed $value The entry.
	 *
	 * @return string The canonical text.
	 */
	private function canonical(mixed $value): string {
		if (is_array($value) === true && array_is_list($value) === false) {
			ksort($value);
		}

		if (is_array($value) === true) {
			$value = array_map(fn (mixed $part): string => $this->canonical(value: $part), $value);
		}

		return (string)json_encode($value);
	}//end canonical()
}//end class
