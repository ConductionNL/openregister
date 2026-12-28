<?php

/**
 * OpenRegister Example Set People
 *
The accounts of an example set: the cast's people with an account, and the
 * service accounts fragments declare. Refuses an account somebody else made, a
 * BSN that fails the eleven test and Nextcloud's administrators group; makes
 * accounts, groups and memberships the record lacks; names what is missing.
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

use DateTimeImmutable;
use DateTimeZone;

/**
 * The accounts, groups and memberships of an example set.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods)            One rule per kind of refusal keeps each one readable.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Every account rule of a set in one place: cast, service accounts, groups.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
 */
class ExampleSetPeople {
	/**
	 * Nextcloud's administrators group, which no example set may add anyone to.
	 */
	private const ADMIN_GROUP = 'admin';

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAccounts      $accounts Nextcloud accounts and groups.
	 * @param ExampleSetRecord        $record   What an install made.
	 * @param ExampleSetProfiles|null $profiles Writes function, role, absence and status; null leaves them out.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetAccounts $accounts,
		private readonly ExampleSetRecord $record,
		private readonly ?ExampleSetProfiles $profiles=null,
	) {
	}//end __construct()

	/**
	 * Groups, accounts and memberships, each written when the record does not hold it.
	 *
	 * @param ExampleSetAccountsInstall $install The plan and the account terms (set id, adoptable ids, password).
	 * @param array<string, mixed>      $record  The record; updated and kept after every step.
	 *
	 * @return array<string, mixed> The account part of the report: `users`, `groups`, `memberships`, `subAdmins`,
	 *                              `passwords` and `dropped`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-accounts-and-groups-come-from-the-cast-and-are-never-taken-over-req-exs-003
	 */
	public function install(ExampleSetAccountsInstall $install, array &$record): array {
		$run = new ExampleSetPeopleRun(install: $install, record: $record);
		$this->installGroups(run: $run);
		$this->installCast(run: $run);
		foreach ($this->serviceAccounts(plan: $install->plan) as $account) {
			$this->installServiceUser(run: $run, account: $account);
		}

		$this->installMemberships(run: $run);
		$this->installSubAdmins(run: $run);
		$record = $run->record;

		return $run->report;
	}//end install()

	/**
	 * Install the account and profile of every cast person who has an account id.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 *
	 * @return void
	 */
	private function installCast(ExampleSetPeopleRun $run): void {
		foreach ($run->install->plan['cast']['people'] as $person) {
			if ((string) ($person['uid'] ?? '') === '') {
				continue;
			}

			$this->installUser(run: $run, person: $person);
			$this->installProfile(run: $run, person: $person);
		}
	}//end installCast()

	/**
	 * Create every declared group the instance lacks, and record it.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 *
	 * @return void
	 */
	private function installGroups(ExampleSetPeopleRun $run): void {
		foreach ((new ExampleSetPeoplePlan())->declaredGroups(plan: $run->install->plan) as $gid => $displayName) {
			$run->report['groups'][$gid] = 'kept';
			if ($this->accounts->groupExists(gid: $gid) === true) {
				$run->report['groups'][$gid] = $this->nameUnnamedGroup(run: $run, gid: $gid);
				continue;
			}

			$this->createGroup(run: $run, gid: $gid, displayName: $displayName);
		}
	}//end installGroups()

	/**
	 * Create one declared group the instance lacks, and record it; a refusal goes under `dropped`.
	 *
	 * @param ExampleSetPeopleRun $run         The install; its report and record grow.
	 * @param string              $gid         The group id.
	 * @param string              $displayName The declared display name.
	 *
	 * @return void
	 */
	private function createGroup(ExampleSetPeopleRun $run, string $gid, string $displayName): void {
		if ($this->accounts->createGroup(gid: $gid, displayName: $displayName) === false) {
			$run->report['dropped'][] = 'group '.$gid.': Nextcloud did not create it';
			return;
		}

		$run->report['groups'][$gid] = 'created';
		$run->record['groups'][]     = $gid;
		$this->written(run: $run);
	}//end createGroup()

	/**
	 * Write the record as the run holds it now.
	 *
	 * @param ExampleSetPeopleRun $run The install.
	 *
	 * @return void
	 */
	private function written(ExampleSetPeopleRun $run): void {
		$this->record->write(set: $run->set(), record: $run->record);
	}//end written()

	/**
	 * Give an existing group that shows only its id the declared display name, and record the name it had.
	 *
	 * @param ExampleSetPeopleRun $run The install; the record gains the old name.
	 * @param string              $gid The group id.
	 *
	 * @return string `named` or `kept`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-group-without-a-name-gets-the-declared-one
	 */
	private function nameUnnamedGroup(ExampleSetPeopleRun $run, string $gid): string {
		$displayName = (new ExampleSetPeoplePlan())->declaredGroups(plan: $run->install->plan)[$gid];
		$current     = $this->accounts->groupName(gid: $gid);
		$unnamed     = self::isUnnamedGroup(current: $current, gid: $gid);
		if ($displayName === '' || $unnamed === false || $this->accounts->setGroupName(gid: $gid, displayName: $displayName) === false) {
			return 'kept';
		}

		$this->recordGroupName(run: $run, gid: $gid, names: ['old' => $current, 'new' => $displayName]);
		$this->written(run: $run);

		return 'named';
	}//end nameUnnamedGroup()

	/**
	 * Whether a group has no display name of its own: none, or its id.
	 *
	 * @param string $current The group's current display name.
	 * @param string $gid     The group id.
	 *
	 * @return bool
	 */
	private static function isUnnamedGroup(string $current, string $gid): bool {
		return $current === '' || $current === $gid;
	}//end isUnnamedGroup()

	/**
	 * Keep the first name change recorded for a group, so a rerun does not overwrite the original.
	 *
	 * @param ExampleSetPeopleRun $run   The run.
	 * @param string              $gid   The group id.
	 * @param array<string,string> $names The old and the new display name.
	 *
	 * @return void
	 */
	private function recordGroupName(ExampleSetPeopleRun $run, string $gid, array $names): void {
		$run->record['groupNames'][$gid] = ($run->record['groupNames'][$gid] ?? $names);
	}//end recordGroupName()

	/**
	 * Add every declared membership the instance lacks, and record it.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 *
	 * @return void
	 */
	private function installMemberships(ExampleSetPeopleRun $run): void {
		foreach ((new ExampleSetPeoplePlan())->declaredMemberships(plan: $run->install->plan) as [$gid, $uid]) {
			$name = $gid.' / '.$uid;
			$run->report['memberships'][$name] = 'kept';
			if ($this->accounts->inGroup(gid: $gid, uid: $uid) === true) {
				continue;
			}

			$this->addMembership(run: $run, pair: [$gid, $uid]);
		}
	}//end installMemberships()

	/**
	 * Add one declared membership the instance lacks, and record it; a refusal goes under `dropped`.
	 *
	 * @param ExampleSetPeopleRun          $run  The install; its report and record grow.
	 * @param array{0: string, 1: string} $pair The group id and the account id.
	 *
	 * @return void
	 */
	private function addMembership(ExampleSetPeopleRun $run, array $pair): void {
		[$gid, $uid] = $pair;
		$name        = $gid.' / '.$uid;
		if ($this->accounts->addToGroup(gid: $gid, uid: $uid) === false) {
			$run->report['dropped'][] = 'membership '.$name.': the group or the account is not there';
			return;
		}

		$run->report['memberships'][$name] = 'created';
		$run->record['memberships'][]      = [$gid, $uid];
		$this->written(run: $run);
	}//end addMembership()

	/**
	 * Make every declared group sub-admin one the instance lacks, and record it.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	private function installSubAdmins(ExampleSetPeopleRun $run): void {
		foreach ($this->declaredSubAdmins(plan: $run->install->plan) as [$gid, $uid]) {
			$name = $gid.' / '.$uid;
			$run->report['subAdmins'][$name] = 'kept';
			if ($this->accounts->isSubAdmin(gid: $gid, uid: $uid) === true) {
				continue;
			}

			if ($this->isForeignGroup(gid: $gid, record: $run->record) === true) {
				$this->skipSubAdmin(run: $run, pair: [$gid, $uid]);
				continue;
			}

			$this->grantSubAdmin(run: $run, pair: [$gid, $uid]);
		}
	}//end installSubAdmins()

	/**
	 * Make one declared group sub-admin the instance lacks, and record it; a refusal goes under `dropped`.
	 *
	 * @param ExampleSetPeopleRun          $run  The install; its report and record grow.
	 * @param array{0: string, 1: string} $pair The group id and the account id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	private function grantSubAdmin(ExampleSetPeopleRun $run, array $pair): void {
		[$gid, $uid] = $pair;
		$name        = $gid.' / '.$uid;
		if ($this->accounts->addSubAdmin(gid: $gid, uid: $uid) === false) {
			$run->report['dropped'][] = 'sub-admin '.$name.': the group or the account is not there';
			return;
		}

		$run->report['subAdmins'][$name] = 'created';
		$run->record['subAdmins'][]      = [$gid, $uid];
		$this->written(run: $run);
	}//end grantSubAdmin()

	/**
	 * Report and record a sub-admin grant skipped on a group the set did not create.
	 *
	 * @param ExampleSetPeopleRun          $run  The install; its report and record grow.
	 * @param array{0: string, 1: string} $pair The group id and the account id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	private function skipSubAdmin(ExampleSetPeopleRun $run, array $pair): void {
		$run->report['subAdmins'][$pair[0].' / '.$pair[1]] = 'skipped';
		if (in_array($pair, $run->record['skippedSubAdmins'] ?? [], true) === true) {
			return;
		}

		$run->record['skippedSubAdmins'][] = $pair;
		$this->written(run: $run);
	}//end skipSubAdmin()

	/**
	 * Every group sub-admin the set declares, as gid and uid pairs: `subAdmins` (cast keys) on a cast or fragment group.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	private function declaredSubAdmins(array $plan): array {
		$pairs = [];
		foreach ($this->groupsWithSubAdmins(plan: $plan) as [$gid, $keys]) {
			foreach ($keys as $key) {
				$uid = (string) ($plan['cast']['people'][$key]['uid'] ?? '');
				if ($uid !== '') {
					$pairs[] = [$gid, $uid];
				}
			}
		}

		return array_values(array_unique($pairs, SORT_REGULAR));
	}//end declaredSubAdmins()

	/**
	 * The cast and fragment groups with their declared sub-admin cast keys.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, array{0: string, 1: array<int, string>}>
	 */
	private function groupsWithSubAdmins(array $plan): array {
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

	/**
	 * One cast account: kept, adopted or created.
	 *
	 * @param ExampleSetPeopleRun  $run    The install; its report and record grow.
	 * @param array<string, mixed> $person The cast person.
	 *
	 * @return void
	 */
	private function installUser(ExampleSetPeopleRun $run, array $person): void {
		$uid = (string) $person['uid'];
		if ($this->accounts->userExists(uid: $uid) === true) {
			$this->keepOrAdopt(run: $run, uid: $uid);
			return;
		}

		$this->installNewUser(run: $run, person: $person);
	}//end installUser()

	/**
	 * Create the account for a cast person that does not exist yet, and report it.
	 *
	 * @param ExampleSetPeopleRun  $run    The install in progress.
	 * @param array<string, mixed> $person The cast person, its uid not yet taken.
	 *
	 * @return void
	 */
	private function installNewUser(ExampleSetPeopleRun $run, array $person): void {
		$uid = (string) $person['uid'];
		$generated = $this->generatedPassword(run: $run);
		$error = $this->createAccount(person: $person, password: $this->passwordOf(run: $run, generated: $generated));
		if ($error !== '') {
			$run->report['dropped'][] = 'account '.$uid.': '.$error;
			return;
		}

		$this->created(run: $run, uid: $uid);
		if ($generated !== '') {
			$run->report['passwords'][$uid] = $generated;
		}
	}//end installNewUser()

	/**
	 * A fresh password when the install terms name none, else the empty string.
	 *
	 * @param ExampleSetPeopleRun $run The install in progress.
	 *
	 * @return string The generated password, or ''.
	 */
	private function generatedPassword(ExampleSetPeopleRun $run): string {
		if ($run->install->terms->password === '') {
			return $this->accounts->newPassword();
		}

		return '';
	}//end generatedPassword()

	/**
	 * The password a new account gets: the generated one, or else the one the terms name.
	 *
	 * @param ExampleSetPeopleRun $run       The install in progress.
	 * @param string              $generated The generated password, or ''.
	 *
	 * @return string The password.
	 */
	private function passwordOf(ExampleSetPeopleRun $run, string $generated): string {
		if ($generated !== '') {
			return $generated;
		}

		return $run->install->terms->password;
	}//end passwordOf()

	/**
	 * Create one account for a cast person.
	 *
	 * @param array<string, mixed> $person   The cast person.
	 * @param string               $password Its password.
	 *
	 * @return string The error, or '' when it was created.
	 */
	private function createAccount(array $person, string $password): string {
		$uid = (string) $person['uid'];

		return $this->accounts->createAccount(
			account: new ExampleSetNewAccount(
				uid: $uid,
				displayName: (string) ($person['displayName'] ?? $uid),
				email: (string) ($person['email'] ?? ''),
				password: $password
			)
		);
	}//end createAccount()

	/**
	 * An account that is there: kept, or adopted when the record does not hold it and the administrator lets the set
	 * use it.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 * @param string              $uid The account id.
	 *
	 * @return void
	 */
	private function keepOrAdopt(ExampleSetPeopleRun $run, string $uid): void {
		$run->report['users'][$uid] = 'kept';
		if (isset($run->record['users'][$uid]) === false && in_array($uid, $run->install->terms->adopt, true) === true) {
			$this->adopted(run: $run, uid: $uid);
		}

		$this->renewPassword(run: $run, uid: $uid);
	}//end keepOrAdopt()

	/**
	 * Give an account the set created the run password, so a changed demo password reaches every demo account.
	 *
	 * An adopted or foreign account keeps its own password.
	 *
	 * @param ExampleSetPeopleRun $run The install in progress.
	 * @param string              $uid The existing account id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
	 */
	private function renewPassword(ExampleSetPeopleRun $run, string $uid): void {
		$password = $run->install->terms->password;
		if ($password === '' || ($run->record['users'][$uid] ?? '') !== 'created') {
			return;
		}

		if ($this->accounts->setPassword(uid: $uid, password: $password) === false) {
			$run->report['dropped'][] = 'account '.$uid.': the run password was not set';
		}
	}//end renewPassword()

	/**
	 * Record and report an account as adopted.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 * @param string              $uid The account id.
	 *
	 * @return void
	 */
	private function adopted(ExampleSetPeopleRun $run, string $uid): void {
		$run->record['users'][$uid] = 'adopted';
		$run->report['users'][$uid] = 'adopted';
		$this->written(run: $run);
	}//end adopted()

	/**
	 * Report and record an account as created.
	 *
	 * @param ExampleSetPeopleRun $run The install; its report and record grow.
	 * @param string              $uid The account id.
	 *
	 * @return void
	 */
	private function created(ExampleSetPeopleRun $run, string $uid): void {
		$run->report['users'][$uid] = 'created';
		$run->record['users'][$uid] = 'created';
		$this->written(run: $run);
	}//end created()

	/**
	 * Write the function, role, absence and status of an account the set created, at every install.
	 *
	 * An account the set adopted is someone else's: it only gains the function and role it lacks, and a value it
	 * holds stays. An account the set found but did not adopt is left alone.
	 *
	 * @param ExampleSetPeopleRun  $run    The install; a part that could not be written goes under `dropped`.
	 * @param array<string, mixed> $person The cast person.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-person-may-carry-a-function-a-role-an-absence-and-a-status
	 */
	private function installProfile(ExampleSetPeopleRun $run, array $person): void {
		$uid  = (string) $person['uid'];
		$held = ($run->record['users'][$uid] ?? null);
		if ($this->profiles === null || in_array($held, ['created', 'adopted'], true) === false) {
			return;
		}

		$profile = $this->profileOf(run: $run, person: $person);
		foreach ($this->profileReasons(uid: $uid, adopted: ($held === 'adopted'), profile: $profile) as $reason) {
			$run->report['dropped'][] = $reason;
		}
	}//end installProfile()

	/**
	 * Install a profile on an account and list what was dropped.
	 *
	 * An adopted account only gains what it lacks; a created one gets the whole profile.
	 *
	 * @param string $uid     The account.
	 * @param bool   $adopted Whether the account was adopted rather than created.
	 * @param array  $profile The profile.
	 *
	 * @return array The reasons the profile dropped something.
	 */
	private function profileReasons(string $uid, bool $adopted, array $profile): array {
		if ($adopted === true) {
			return $this->profiles->fillMissing(uid: $uid, profile: $profile);
		}

		return $this->profiles->apply(uid: $uid, profile: $profile);
	}//end profileReasons()

	/**
	 * The profile of a cast person, dated today in the plan's time zone.
	 *
	 * @param ExampleSetPeopleRun  $run    The install.
	 * @param array<string, mixed> $person The cast person.
	 *
	 * @return array<string, mixed>
	 */
	private function profileOf(ExampleSetPeopleRun $run, array $person): array {
		$today = new DateTimeImmutable('today', new DateTimeZone((string) ($run->install->plan['timezone'] ?? 'UTC')));

		return $this->profiles->fromPerson(person: $person, today: $today);
	}//end profileOf()

	/**
	 * One service account: kept, adopted or created with a password nobody ever sees.
	 *
	 * Nextcloud has no account without a password, so the account gets a long
	 * random one that is neither shown nor stored: nobody can sign in with it,
	 * and the account stays enabled for the app that runs work as it.
	 *
	 * @param ExampleSetPeopleRun  $run     The install; its report and record grow. The password is not used.
	 * @param array<string, mixed> $account The declared service account.
	 *
	 * @return void
	 */
	private function installServiceUser(ExampleSetPeopleRun $run, array $account): void {
		$uid = (string) $account['uid'];
		if ($this->accounts->userExists(uid: $uid) === true) {
			$this->keepOrAdopt(run: $run, uid: $uid);
			return;
		}

		$this->installNewServiceUser(run: $run, account: $account);
	}//end installServiceUser()

	/**
	 * Create a declared service account that does not exist yet, adopting one another writer made meanwhile.
	 *
	 * @param ExampleSetPeopleRun  $run     The install in progress.
	 * @param array<string, mixed> $account The declared service account.
	 *
	 * @return void
	 */
	private function installNewServiceUser(ExampleSetPeopleRun $run, array $account): void {
		$uid = (string) $account['uid'];
		$error = $this->createServiceAccount(account: $account);
		if ($error === ExampleSetAccounts::ALREADY_EXISTS && isset($run->record['users'][$uid]) === false) {
			// Another writer made the declared account in between: the set adopts it, so remove leaves it.
			$this->adopted(run: $run, uid: $uid);
			return;
		}

		if ($error !== '') {
			$run->report['dropped'][] = 'service account '.$uid.': '.$error;
			return;
		}

		$this->created(run: $run, uid: $uid);
	}//end installNewServiceUser()

	/**
	 * Create one service account: no address, and a password nobody is given.
	 *
	 * @param array<string, mixed> $account The declared service account.
	 *
	 * @return string The error, or '' when it was created.
	 */
	private function createServiceAccount(array $account): string {
		return $this->accounts->createAccount(
			account: new ExampleSetNewAccount(
				uid: (string) $account['uid'],
				displayName: (string) $account['displayName'],
				email: '',
				password: $this->accounts->newPassword().$this->accounts->newPassword()
			)
		);
	}//end createServiceAccount()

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
		foreach ($this->serviceAccounts(plan: $plan) as $account) {
			if (in_array($account['uid'], $castUids, true) === true) {
				$refusals[] = 'service account "'.$account['key'].'": the account id '.$account['uid'].' is a cast member\'s';
			}

			$refusals = array_merge($refusals, $this->accountRefusals(uid: $account['uid'], vouched: $vouched));
		}

		return $refusals;
	}//end serviceAccountRefusals()

	/**
	 * Whether a group exists and this set did not create it.
	 *
	 * A sub-admin manages the group's accounts, so making a cast person one of a
	 * group somebody else runs would hand out that group behind its owner's
	 * back. Such a grant is skipped, never made; the rest of the set installs
	 * and the skipped grant is reported under `missing` (decided 8 Dec 2026, on
	 * dossiq's KvK set: dossiq and OpenRegister themselves create the groups the
	 * set names sub-admins of, so refusing the whole set left no set at all).
	 * Members are not affected: a set adds its cast to groups an app made
	 * (dossiq's `behandelaars`), which the example-sets spec requires.
	 *
	 * @param string               $gid    The group id.
	 * @param array<string, mixed> $record The set's record.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-group-may-name-its-sub-admins-from-the-cast
	 */
	private function isForeignGroup(string $gid, array $record): bool {
		$own = array_map('strval', (array) ($record['groups'] ?? []));

		return in_array($gid, $own, true) === false && $this->accounts->groupExists(gid: $gid) === true;
	}//end isForeignGroup()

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
		foreach (array_keys((new ExampleSetPeoplePlan())->declaredGroups(plan: $plan)) as $gid) {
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
		foreach ($this->groupsWithSubAdmins(plan: $plan) as [$gid, $keys]) {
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
		$castFile = 'openregister/'.ExampleSetCatalogue::FOLDER.'/'.$plan['set'].'.json';
		$person   = $plan['cast']['people'][$key];

		return array_merge(
			self::bsnRefusals(person: $person, key: $key, castFile: $castFile),
			self::castGroupRefusals(plan: $plan, person: $person, key: $key, castFile: $castFile)
		);
	}//end personRefusals()

	/**
	 * The refusal for a cast person whose BSN fails the eleven test, or none.
	 *
	 * @param array<string,mixed> $person   The cast person.
	 * @param string              $key      The person's cast key.
	 * @param string              $castFile The cast file, for the message.
	 *
	 * @return list<string>
	 */
	private static function bsnRefusals(array $person, string $key, string $castFile): array {
		$bsn = (string) ($person['bsn'] ?? '');
		if ($bsn !== '' && self::passesElevenTest(bsn: $bsn) === false) {
			return [$castFile.': cast "'.$key.'": BSN '.$bsn.' fails the eleven test'];
		}

		return [];
	}//end bsnRefusals()

	/**
	 * The refusals for the groups a cast person names that are not cast groups.
	 *
	 * @param array<string,mixed> $plan     The install plan.
	 * @param array<string,mixed> $person   The cast person.
	 * @param string              $key      The person's cast key.
	 * @param string              $castFile The cast file, for the message.
	 *
	 * @return list<string>
	 */
	private static function castGroupRefusals(array $plan, array $person, string $key, string $castFile): array {
		$refusals = [];
		foreach ((array) ($person['groups'] ?? []) as $groupKey) {
			if (isset($plan['cast']['groups'][$groupKey]) === false) {
				$refusals[] = $castFile.': cast "'.$key.'": group "'.$groupKey.'" is not a cast group';
			}
		}

		return $refusals;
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
				$refusals = array_merge($refusals, self::groupMemberRefusals(plan: $plan, file: $fragment['file'], group: $group));
			}
		}

		return $refusals;
	}//end memberRefusals()

	/**
	 * The refusals for the members of one fragment group that are not cast people with an account.
	 *
	 * @param array<string,mixed> $plan  The install plan.
	 * @param string              $file  The fragment file, for the message.
	 * @param array<string,mixed> $group The declared group.
	 *
	 * @return list<string>
	 */
	private static function groupMemberRefusals(array $plan, string $file, array $group): array {
		$refusals = [];
		foreach ((array) ($group['members'] ?? []) as $member) {
			if (($plan['cast']['people'][$member]['uid'] ?? '') === '') {
				$refusals[] = self::memberRefusal(file: $file, group: $group, member: $member);
			}
		}

		return $refusals;
	}//end groupMemberRefusals()

	/**
	 * The refusal message for a group member that is not a cast person with an account.
	 *
	 * @param string              $file   The fragment file.
	 * @param array<string,mixed> $group  The declared group.
	 * @param mixed               $member The member's cast key.
	 *
	 * @return string
	 */
	private static function memberRefusal(string $file, array $group, mixed $member): string {
		return $file.': group "'.($group['group'] ?? '').'": "'.$member.'" is not a cast person with an account';
	}//end memberRefusal()

	/**
	 * The recorded accounts, groups and memberships that are not on the instance.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	public function missing(array $record): array {
		return array_merge(
			$this->missingAccountsAndGroups(record: $record),
			$this->missingMembershipsAndSubAdmins(record: $record)
		);
	}//end missing()

	/**
	 * The recorded accounts and groups that are not on the instance.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string> What is missing, accounts first.
	 */
	private function missingAccountsAndGroups(array $record): array {
		$missing = [];
		foreach (array_keys($record['users']) as $uid) {
			if ($this->accounts->userExists(uid: $uid) === false) {
				$missing[] = 'account '.$uid;
			}
		}

		foreach ($record['groups'] as $gid) {
			if ($this->accounts->groupExists(gid: $gid) === false) {
				$missing[] = 'group '.$gid;
			}
		}

		return $missing;
	}//end missingAccountsAndGroups()

	/**
	 * The recorded memberships and sub-admin rights that are not on the instance.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string> What is missing, memberships first.
	 */
	private function missingMembershipsAndSubAdmins(array $record): array {
		$missing = [];
		foreach ($record['memberships'] as [$gid, $uid]) {
			if ($this->accounts->inGroup(gid: $gid, uid: $uid) === false) {
				$missing[] = 'membership '.$gid.' / '.$uid;
			}
		}

		return array_merge($missing, $this->missingSubAdmins(record: $record));
	}//end missingMembershipsAndSubAdmins()

	/**
	 * The recorded sub-admin rights, granted or skipped, that are not on the instance.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string> What is missing, granted rights first.
	 */
	private function missingSubAdmins(array $record): array {
		$missing = [];
		foreach ($this->notSubAdmins(pairs: ($record['subAdmins'] ?? [])) as [$gid, $uid]) {
			$missing[] = 'sub-admin '.$gid.' / '.$uid;
		}

		foreach ($this->notSubAdmins(pairs: ($record['skippedSubAdmins'] ?? [])) as [$gid, $uid]) {
			$missing[] = 'sub-admin '.$gid.' / '.$uid.': not granted, the group exists and this set did not create it';
		}

		return $missing;
	}//end missingSubAdmins()

	/**
	 * The group and uid pairs where the uid is not a sub-admin of the group.
	 *
	 * @param array $pairs The group and uid pairs.
	 *
	 * @return array The pairs that are not sub-admin grants.
	 */
	private function notSubAdmins(array $pairs): array {
		$missing = [];
		foreach ($pairs as [$gid, $uid]) {
			if ($this->accounts->isSubAdmin(gid: $gid, uid: $uid) === false) {
				$missing[] = [$gid, $uid];
			}
		}

		return $missing;
	}//end notSubAdmins()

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
		return (new ExampleSetPeoplePlan())->serviceAccounts(plan: $plan);
	}//end serviceAccounts()

	/**
	 * The groups this set created, or will create because the instance lacks them: a group that was there before the
	 * set is not the set's.
	 *
	 * @param array<string, mixed> $plan   The plan.
	 * @param array<string, mixed> $record The record.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-grants-on-its-objects
	 */
	public function groupsOfSet(array $plan, array $record): array {
		$gids = array_values(array_filter((array) ($record['groups'] ?? []), 'is_string'));
		foreach (array_keys((new ExampleSetPeoplePlan())->declaredGroups(plan: $plan)) as $gid) {
			if (in_array((string) $gid, $gids, true) === false && $this->accounts->groupExists(gid: (string) $gid) === false) {
				$gids[] = (string) $gid;
			}
		}

		return $gids;
	}//end groupsOfSet()

	/**
	 * Every account id the set declares: its cast members' and its service accounts'.
	 *
	 * These are the accounts an install writes before any object, so an object
	 * may name one in a property of format `user` before it exists.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function declaredUids(array $plan): array {
		$uids = [];
		foreach ($plan['cast']['people'] as $person) {
			$uids[] = (string) ($person['uid'] ?? '');
		}

		foreach ($this->serviceAccounts(plan: $plan) as $account) {
			$uids[] = (string) ($account['uid'] ?? '');
		}

		return array_values(array_unique(array_filter($uids, static fn (string $uid): bool => $uid !== '')));
	}//end declaredUids()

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
