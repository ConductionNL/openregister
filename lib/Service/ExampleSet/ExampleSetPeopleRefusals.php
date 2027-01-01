<?php

/**
 * OpenRegister Example Set People Refusals
 *
 * What an example set's accounts and groups refuse before anything is written: a BSN
 * that fails the eleven test, Nextcloud's administrators group, a member or sub-admin
 * that is not in the cast, and an account that belongs to somebody else.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Refusals of an example set's cast, service accounts, groups and members.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
 */
final class ExampleSetPeopleRefusals {
	/**
	 * Nextcloud's administrators group, which no example set may add anyone to.
	 */
	private const ADMIN_GROUP = 'admin';

	/**
	 * Reads the plan's declared groups and service accounts.
	 *
	 * @var ExampleSetPeoplePlan
	 */
	private readonly ExampleSetPeoplePlan $plan;

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAccounts $accounts Nextcloud accounts and groups.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetAccounts $accounts,
	) {
		$this->plan = new ExampleSetPeoplePlan();
	}//end __construct()

	/**
	 * What the cast refuses: a BSN that fails the eleven test, a group or member
	 * that is not in the cast, an account that belongs to somebody else.
	 *
	 * @param array<string, mixed>      $plan    The plan.
	 * @param ExampleSetVouchedAccounts $vouched The record and the adoptable account ids.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
	 */
	public function refusals(array $plan, ExampleSetVouchedAccounts $vouched): array {
		return array_merge(
			$this->castRefusals(plan: $plan, vouched: $vouched),
			$this->serviceAccountRefusals(plan: $plan, vouched: $vouched),
			$this->groupRefusals(plan: $plan),
			$this->memberRefusals(plan: $plan)
		);
	}//end refusals()

	/**
	 * What the cast people refuse, person by person: their own refusals, then their account's.
	 *
	 * @param array<string, mixed>      $plan    The plan.
	 * @param ExampleSetVouchedAccounts $vouched The record and the adoptable account ids.
	 *
	 * @return array<int, string>
	 */
	private function castRefusals(array $plan, ExampleSetVouchedAccounts $vouched): array {
		$refusals = [];
		foreach ($plan['cast']['people'] as $key => $person) {
			$refusals = array_merge(
				$refusals,
				$this->personRefusals(plan: $plan, key: (string) $key),
				$this->accountRefusals(uid: (string) ($person['uid'] ?? ''), vouched: $vouched)
			);
		}

		return $refusals;
	}//end castRefusals()

	/**
	 * What the service accounts refuse: an account id a cast member has, and an account that is somebody else's.
	 *
	 * @param array<string, mixed>      $plan    The plan.
	 * @param ExampleSetVouchedAccounts $vouched The record and the adoptable account ids.
	 *
	 * @return array<int, string>
	 */
	private function serviceAccountRefusals(array $plan, ExampleSetVouchedAccounts $vouched): array {
		$refusals = [];
		$castUids = array_filter(array_map(static fn (array $person): string => (string) ($person['uid'] ?? ''), $plan['cast']['people']));
		foreach ($this->plan->serviceAccounts(plan: $plan) as $account) {
			if (in_array($account['uid'], $castUids, true) === true) {
				$refusals[] = 'service account "'.$account['key'].'": the account id '.$account['uid'].' is a cast member\'s';
			}

			$refusals = array_merge($refusals, $this->accountRefusals(uid: $account['uid'], vouched: $vouched));
		}

		return $refusals;
	}//end serviceAccountRefusals()

	/**
	 * What the declared groups refuse: Nextcloud's administrators group, and a sub-admin that is not a cast person
	 * with an account.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, string>
	 */
	private function groupRefusals(array $plan): array {
		$refusals = [];
		foreach (array_keys($this->plan->declaredGroups(plan: $plan)) as $gid) {
			if (strtolower($gid) === self::ADMIN_GROUP) {
				$refusals[] = 'group "'.$gid.'": an example set never adds anyone to Nextcloud\'s administrators.'
					.' Give the person an app admin group in a fragment instead.';
			}
		}

		return array_merge($refusals, $this->subAdminRefusals(plan: $plan));
	}//end groupRefusals()

	/**
	 * Declared sub-admins that are not cast people with an account.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, string>
	 */
	private function subAdminRefusals(array $plan): array {
		$refusals = [];
		foreach ($this->plan->groupsWithSubAdmins(plan: $plan) as [$gid, $keys]) {
			foreach ($keys as $key) {
				if (($plan['cast']['people'][$key]['uid'] ?? '') === '') {
					$refusals[] = 'group "'.$gid.'": sub-admin "'.$key.'" is not a cast person with an account';
				}
			}
		}

		return $refusals;
	}//end subAdminRefusals()

	/**
	 * What one cast person refuses: a BSN that fails the eleven test, a group that is not in the cast.
	 *
	 * @param array<string, mixed> $plan The plan.
	 * @param string               $key  The cast key.
	 *
	 * @return array<int, string>
	 */
	private function personRefusals(array $plan, string $key): array {
		$where  = 'openregister/'.ExampleSetCatalogue::FOLDER.'/'.$plan['set'].'.json: cast "'.$key.'"';
		$person = $plan['cast']['people'][$key];

		return array_merge(
			self::bsnRefusals(person: $person, where: $where),
			self::castGroupRefusals(groupKeys: self::unknownGroups(plan: $plan, person: $person), where: $where)
		);
	}//end personRefusals()

	/**
	 * The refusal for a cast person whose BSN fails the eleven test, or none.
	 *
	 * @param array<string,mixed> $person The cast person.
	 * @param string              $where  The cast file and the person's cast key, for the message.
	 *
	 * @return list<string>
	 */
	private static function bsnRefusals(array $person, string $where): array {
		$bsn = (string) ($person['bsn'] ?? '');
		if ($bsn !== '' && self::passesElevenTest(bsn: $bsn) === false) {
			return [$where.': BSN '.$bsn.' fails the eleven test'];
		}

		return [];
	}//end bsnRefusals()

	/**
	 * The groups a cast person names that are not cast groups, in the order the person names them.
	 *
	 * @param array<string,mixed> $plan   The install plan.
	 * @param array<string,mixed> $person The cast person.
	 *
	 * @return list<mixed>
	 */
	private static function unknownGroups(array $plan, array $person): array {
		$unknown = [];
		foreach ((array) ($person['groups'] ?? []) as $groupKey) {
			if (isset($plan['cast']['groups'][$groupKey]) === false) {
				$unknown[] = $groupKey;
			}
		}

		return $unknown;
	}//end unknownGroups()

	/**
	 * The refusals for the groups a cast person names that are not cast groups.
	 *
	 * @param list<mixed> $groupKeys The groups that are not cast groups.
	 * @param string      $where     The cast file and the person's cast key, for the message.
	 *
	 * @return list<string>
	 */
	private static function castGroupRefusals(array $groupKeys, string $where): array {
		return array_map(
			static fn (mixed $groupKey): string => $where.': group "'.$groupKey.'" is not a cast group',
			$groupKeys
		);
	}//end castGroupRefusals()

	/**
	 * Why an account id cannot be used: it exists, and neither the record nor the administrator vouches for it.
	 *
	 * @param string                    $uid     The account id, or '' for a person without an account.
	 * @param ExampleSetVouchedAccounts $vouched The record and the adoptable account ids.
	 *
	 * @return array<int, string>
	 */
	private function accountRefusals(string $uid, ExampleSetVouchedAccounts $vouched): array {
		if ($uid === '' || $vouched->vouchFor(uid: $uid) === true || $this->accounts->userExists(uid: $uid) === false) {
			return [];
		}

		return [
			'account "'.$uid.'" exists and this set did not create it, so it is left alone.'
			.' Pass --adopt='.$uid.' to let the set use it; remove will then leave it in place.',
		];
	}//end accountRefusals()

	/**
	 * Fragment group members that are not cast people with an account.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, string>
	 */
	private function memberRefusals(array $plan): array {
		$refusals = [];
		foreach ($plan['fragments'] as $fragment) {
			foreach ($fragment['groups'] as $group) {
				$where = $fragment['file'].': group "'.($group['group'] ?? '').'"';
				foreach (self::membersWithoutAccount(plan: $plan, group: $group) as $member) {
					$refusals[] = self::memberRefusal(where: $where, member: $member);
				}
			}
		}

		return $refusals;
	}//end memberRefusals()

	/**
	 * The members of one fragment group that are not cast people with an account, in order.
	 *
	 * @param array<string,mixed> $plan  The install plan.
	 * @param array<string,mixed> $group The declared group.
	 *
	 * @return list<mixed>
	 */
	private static function membersWithoutAccount(array $plan, array $group): array {
		$members = [];
		foreach ((array) ($group['members'] ?? []) as $member) {
			if (($plan['cast']['people'][$member]['uid'] ?? '') === '') {
				$members[] = $member;
			}
		}

		return $members;
	}//end membersWithoutAccount()

	/**
	 * The refusal message for a group member that is not a cast person with an account.
	 *
	 * @param string $where  The fragment file and the group, for the message.
	 * @param mixed  $member The member's cast key.
	 *
	 * @return string
	 */
	private static function memberRefusal(string $where, mixed $member): string {
		return $where.': "'.$member.'" is not a cast person with an account';
	}//end memberRefusal()

	/**
	 * Whether a BSN passes the eleven test.
	 *
	 * @param string $bsn Nine digits.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public static function passesElevenTest(string $bsn): bool {
		if (preg_match('/^\d{9}$/', $bsn) !== 1) {
			return false;
		}

		$sum = 0;
		for ($i = 0; $i < 8; $i++) {
			$sum += ((int) $bsn[$i] * (9 - $i));
		}

		$sum -= (int) $bsn[8];

		return $sum % 11 === 0;
	}//end passesElevenTest()
}//end class
