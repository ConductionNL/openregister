<?php

/**
 * The people part of an example set plan, read without touching the instance.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * The groups, memberships and service accounts an example set plan declares.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
 */
final class ExampleSetPeoplePlan {

	/**
	 * Every group the set declares: cast groups and fragment groups, gid to display name.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
	 */
	public function declaredGroups(array $plan): array {
		$groups = [];
		foreach ($plan['cast']['groups'] as $key => $group) {
			$groups[(string) ($group['gid'] ?? $key)] = (string) ($group['displayName'] ?? '');
		}

		$groups = self::withFragmentGroups(plan: $plan, groups: $groups);
		foreach ($this->serviceAccounts(plan: $plan) as $account) {
			foreach ($account['groups'] as $gid) {
				$groups[$gid] ??= '';
			}
		}

		return $groups;
	}//end declaredGroups()

	/**
	 * The groups with every fragment group not already among them added, gid to display name.
	 *
	 * @param array<string, mixed>  $plan   The plan.
	 * @param array<string, string> $groups The groups so far.
	 *
	 * @return array<string, string>
	 */
	private static function withFragmentGroups(array $plan, array $groups): array {
		foreach ($plan['fragments'] as $fragment) {
			foreach ($fragment['groups'] as $group) {
				$gid = (string) ($group['group'] ?? '');
				if ($gid !== '' && isset($groups[$gid]) === false) {
					$groups[$gid] = (string) ($group['displayName'] ?? '');
				}
			}
		}

		return $groups;
	}//end withFragmentGroups()

	/**
	 * Every membership the set declares, as gid and uid pairs.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
	 */
	public function declaredMemberships(array $plan): array {
		$pairs = array_merge(
			$this->castMemberships(plan: $plan),
			$this->fragmentMemberships(plan: $plan),
			$this->serviceAccountMemberships(plan: $plan)
		);

		return array_values(array_unique($pairs, SORT_REGULAR));
	}//end declaredMemberships()

	/**
	 * The memberships the cast's people declare, as [gid, uid] pairs.
	 *
	 * @param array<string, mixed> $plan The resolved plan.
	 *
	 * @return array<int, array{0: string, 1: string}> The pairs.
	 */
	private function castMemberships(array $plan): array {
		$pairs = [];
		foreach ($plan['cast']['people'] as $person) {
			$uid = (string) ($person['uid'] ?? '');
			foreach ((array) ($person['groups'] ?? []) as $groupKey) {
				$group = $plan['cast']['groups'][$groupKey];
				$pairs[] = [(string) ($group['gid'] ?? $groupKey), $uid];
			}
		}

		return $pairs;
	}//end castMemberships()

	/**
	 * The memberships the fragments' groups declare, as [gid, uid] pairs.
	 *
	 * @param array<string, mixed> $plan The resolved plan.
	 *
	 * @return array<int, array{0: string, 1: string}> The pairs.
	 */
	private function fragmentMemberships(array $plan): array {
		$pairs = [];
		foreach ($plan['fragments'] as $fragment) {
			foreach ($fragment['groups'] as $group) {
				foreach ((array) ($group['members'] ?? []) as $member) {
					$pairs[] = [(string) $group['group'], (string) $plan['cast']['people'][$member]['uid']];
				}
			}
		}

		return $pairs;
	}//end fragmentMemberships()

	/**
	 * The memberships the service accounts declare, as [gid, uid] pairs.
	 *
	 * @param array<string, mixed> $plan The resolved plan.
	 *
	 * @return array<int, array{0: string, 1: string}> The pairs.
	 */
	private function serviceAccountMemberships(array $plan): array {
		$pairs = [];
		foreach ($this->serviceAccounts(plan: $plan) as $account) {
			foreach ($account['groups'] as $gid) {
				$pairs[] = [$gid, $account['uid']];
			}
		}

		return $pairs;
	}//end serviceAccountMemberships()

	/**
	 * Every service account the fragments declare.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, array{key: string, uid: string, displayName: string, groups: array<int, string>}>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-service-accounts-req-exs-014
	 */
	public function serviceAccounts(array $plan): array {
		$accounts = [];
		foreach ($plan['fragments'] as $fragment) {
			foreach (($fragment['serviceAccounts'] ?? []) as $account) {
				$accounts[] = $account;
			}
		}

		return $accounts;
	}//end serviceAccounts()

	/**
	 * The cast and fragment groups with their declared sub-admin cast keys.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, array{0: string, 1: array<int, string>}>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	public function groupsWithSubAdmins(array $plan): array {
		$groups = [...self::castGroupSubAdmins(plan: $plan), ...self::fragmentGroupSubAdmins(plan: $plan)];

		return array_values(array_filter($groups, static fn (array $group): bool => $group[0] !== '' && $group[1] !== []));
	}//end groupsWithSubAdmins()

	/**
	 * The group id and sub-admin uids of every cast group.
	 *
	 * @param array<string,mixed> $plan The install plan.
	 *
	 * @return list<array{0: string, 1: list<string>}>
	 */
	private static function castGroupSubAdmins(array $plan): array {
		$groups = [];
		foreach ($plan['cast']['groups'] as $key => $group) {
			$groups[] = [(string) ($group['gid'] ?? $key), self::subAdminsOf(group: $group)];
		}

		return $groups;
	}//end castGroupSubAdmins()

	/**
	 * The group id and sub-admin uids of every group a fragment declares.
	 *
	 * @param array<string,mixed> $plan The install plan.
	 *
	 * @return list<array{0: string, 1: list<string>}>
	 */
	private static function fragmentGroupSubAdmins(array $plan): array {
		$groups = [];
		foreach ($plan['fragments'] as $fragment) {
			foreach ($fragment['groups'] as $group) {
				$groups[] = [(string) ($group['group'] ?? ''), self::subAdminsOf(group: $group)];
			}
		}

		return $groups;
	}//end fragmentGroupSubAdmins()

	/**
	 * The sub-admin uids a group declares, as strings.
	 *
	 * @param array<string,mixed> $group The declared group.
	 *
	 * @return list<string>
	 */
	private static function subAdminsOf(array $group): array {
		return array_map('strval', (array) ($group['subAdmins'] ?? []));
	}//end subAdminsOf()
}//end class
