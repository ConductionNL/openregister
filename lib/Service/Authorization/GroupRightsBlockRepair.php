<?php

/**
 * OpenRegister GroupRightsBlockRepair: one authorization block repaired to the rights its app declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

/**
 * Repairs one live authorization block (or one action's rule list) against
 * the declared one: a declared rule that is missing is restored, a rule of a
 * declared group that is not declared is removed, and rules of any other
 * group stay. Pure: it reads and writes nothing but the arrays it is given.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
 */
final class GroupRightsBlockRepair {

	/**
	 * Constructor.
	 *
	 * @param DeclaredGroupRights $rights Reads the group and the key of a rule.
	 */
	public function __construct(private readonly DeclaredGroupRights $rights) {
	}//end __construct()

	/**
	 * The new rules of one authorization action, and what changed, for the groups an app declares.
	 *
	 * The live order is kept; restored rules are appended in declared order.
	 *
	 * @param list<mixed>                                  $live The live rules.
	 * @param array{declared: list<mixed>, groups: string[]} $want The declared rules and the groups the app declares.
	 *
	 * @return array{rules: list<mixed>, restored: list<mixed>, removed: list<mixed>}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function repairRules(array $live, array $want): array {
		$declared = $want['declared'];
		$managed = $want['groups'];
		$declaredKeys = array_map($this->rights->ruleKey(...), $declared);
		$rules = [];
		$removed = [];
		$present = [];
		foreach ($live as $rule) {
			$key = $this->rights->ruleKey(rule: $rule);
			if ($this->isManaged(rule: $rule, managed: $managed) === true && in_array($key, $declaredKeys, true) === false) {
				$removed[] = $rule;
				continue;
			}

			$rules[] = $rule;
			$present[] = $key;
		}

		$restored = $this->missingRules(declared: $declared, present: $present);

		return ['rules' => array_merge($rules, $restored), 'restored' => $restored, 'removed' => $removed];
	}//end repairRules()

	/**
	 * Whether a rule names one of the groups an app declares.
	 *
	 * @param mixed    $rule    The rule.
	 * @param string[] $managed The groups the app declares.
	 *
	 * @return bool True when the rule's group is managed by the app.
	 */
	private function isManaged(mixed $rule, array $managed): bool {
		$group = $this->rights->groupOf(rule: $rule);

		return $group !== null && in_array($group, $managed, true) === true;
	}//end isManaged()

	/**
	 * The declared rules whose key is not present yet, in declared order and each key once.
	 *
	 * @param list<mixed> $declared The declared rules.
	 * @param string[]    $present  The keys of the rules that are kept.
	 *
	 * @return list<mixed> The rules to restore.
	 */
	private function missingRules(array $declared, array $present): array {
		$missing = [];
		foreach ($declared as $rule) {
			$key = $this->rights->ruleKey(rule: $rule);
			if (in_array($key, $present, true) === false) {
				$missing[] = $rule;
				$present[] = $key;
			}
		}

		return $missing;
	}//end missingRules()

	/**
	 * Repair one authorization block for the groups an app declares.
	 *
	 * @param array<string, mixed>                                       $live The live block.
	 * @param array{declared: array<string, list<mixed>>, groups: string[]} $want The declared rights, by action, and the groups the app declares.
	 *
	 * @return array{block: array<string, mixed>, changes: list<array{group: string, action: string, direction: string}>}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function repairBlock(array $live, array $want): array {
		$declared = $want['declared'];
		$block = $live;
		$changes = [];
		$emptied = [];
		foreach (self::rightsActions(live: $live, declared: $declared) as $action) {
			$repair = $this->repairRules(
				live: array_values($live[$action] ?? []),
				want: ['declared' => ($declared[$action] ?? []), 'groups' => $want['groups']]
			);
			if (self::isUnchanged(repair: $repair) === true) {
				continue;
			}

			$block[$action] = $repair['rules'];
			if ($repair['rules'] === [] && array_key_exists($action, $declared) === false) {
				// The action was not declared at all: it goes back to absent, not to an empty list.
				unset($block[$action]);
				$emptied[] = $action;
			}

			$changes = array_merge($changes, $this->describeRepair(repair: $repair, action: $action));
		}//end foreach

		return ['block' => self::closeEmptied(block: $block, emptied: $emptied), 'changes' => $changes];
	}//end repairBlock()

	/**
	 * The keys of a live or declared block that hold rules, live order first.
	 *
	 * @param array<string, mixed>       $live     The live block.
	 * @param array<string, list<mixed>> $declared The declared rights, by action.
	 *
	 * @return list<mixed> The actions whose rules may be repaired.
	 */
	private static function rightsActions(array $live, array $declared): array {
		$actions = [];
		foreach (array_unique(array_merge(array_keys($live), array_keys($declared))) as $action) {
			if (self::isRightsAction(action: $action, live: $live) === true) {
				$actions[] = $action;
			}
		}

		return $actions;
	}//end rightsActions()

	/**
	 * Whether a repair of one action restored and removed nothing.
	 *
	 * @param array{rules: list<mixed>, restored: list<mixed>, removed: list<mixed>} $repair The repair.
	 *
	 * @return bool True when nothing changed.
	 */
	private static function isUnchanged(array $repair): bool {
		return $repair['restored'] === [] && $repair['removed'] === [];
	}//end isUnchanged()

	/**
	 * An emptied block keeps its emptied actions as empty lists.
	 *
	 * An empty block is open to everyone: the emptied actions stay as empty lists, refused to all.
	 *
	 * @param array<string, mixed> $block   The repaired block.
	 * @param list<string>         $emptied The actions that went back to absent.
	 *
	 * @return array<string, mixed> The block to store.
	 */
	private static function closeEmptied(array $block, array $emptied): array {
		if ($block === [] && $emptied !== []) {
			return array_fill_keys($emptied, []);
		}

		return $block;
	}//end closeEmptied()

	/**
	 * The changes of one repaired action: restored rules first, then removed ones.
	 *
	 * @param array{rules: list<mixed>, restored: list<mixed>, removed: list<mixed>} $repair The repair.
	 * @param string                                                                $action The action.
	 *
	 * @return list<array{group: string, action: string, direction: string}>
	 */
	private function describeRepair(array $repair, string $action): array {
		return array_merge(
			$this->describe(rules: $repair['restored'], action: $action, direction: GroupRightsReconciler::RESTORED),
			$this->describe(rules: $repair['removed'], action: $action, direction: GroupRightsReconciler::REMOVED)
		);
	}//end describeRepair()

	/**
	 * Whether a block key holds rules: an action, not the role map or a flag such as `public: true`.
	 *
	 * @param mixed                $action The key.
	 * @param array<string, mixed> $live   The live block.
	 *
	 * @return bool True for an action whose rules may be repaired.
	 */
	private static function isRightsAction(mixed $action, array $live): bool {
		if (is_string($action) === false || $action === 'roles') {
			return false;
		}

		return isset($live[$action]) === false || is_array($live[$action]) === true;
	}//end isRightsAction()

	/**
	 * One change per rule, naming its group.
	 *
	 * @param list<mixed> $rules     The rules.
	 * @param string      $action    The action.
	 * @param string      $direction Restored or removed.
	 *
	 * @return list<array{group: string, action: string, direction: string}>
	 */
	private function describe(array $rules, string $action, string $direction): array {
		$changes = [];
		foreach ($rules as $rule) {
			$changes[] = ['group' => (string)$this->rights->groupOf(rule: $rule), 'action' => $action, 'direction' => $direction];
		}

		return $changes;
	}//end describe()
}//end class
