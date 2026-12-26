<?php

/**
 * Removes the accounts, groups, memberships and organisations an example set made.
 *
 * Split from ExampleSetRemover, which decides the order and keeps the record;
 * this does the account-side deletes and counts them in the run's report.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;

/**
 * The account-side part of an example set's remove: memberships, groups, accounts and organisations.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */
final class ExampleSetAccountsTeardown {

	/**
	 * The delete outcomes that keep an organisation: the report list it is named in, and why.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const KEPT = [
		ExampleSetInstance::FAILED => ['failed', ''],
		ExampleSetInstance::LEFT   => ['left', ', which has members the set did not add'],
		ExampleSetInstance::IN_USE => ['left', ', which objects the set did not remove still belong to'],
	];

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAccounts $accounts The accounts and groups.
	 * @param ExampleSetInstance $instance Deletes the OpenRegister organisations the set created.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetAccounts $accounts,
		private readonly ExampleSetInstance $instance,
	) {
	}//end __construct()

	/**
	 * Take the sub-admins and the members the set added out of their groups.
	 *
	 * @param ExampleSetRemovalRun $run The remove; loses what was taken out, counts and failures are added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function memberships(ExampleSetRemovalRun $run): void {
		$removal = new ExampleSetAccountsRemoval(accounts: $this->accounts);
		$run->record['subAdmins']   = $removal->removeSubAdmins(pairs: $run->record['subAdmins'], report: $run->report);
		$run->record['memberships'] = $removal->removeMembers(pairs: $run->record['memberships'], report: $run->report);
	}//end memberships()

	/**
	 * Restore renamed groups and delete the groups the set created.
	 *
	 * @param ExampleSetRemovalRun $run The remove; loses what is gone, counts and failures are added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function groups(ExampleSetRemovalRun $run): void {
		$removal = new ExampleSetAccountsRemoval(accounts: $this->accounts);
		$run->record['groupNames'] = $removal->restoreGroupNames(names: $run->record['groupNames']);
		$run->record['groups']     = $removal->deleteGroups(groups: $run->record['groups'], report: $run->report);
	}//end groups()

	/**
	 * Delete created accounts; forget adopted accounts.
	 *
	 * @param ExampleSetRemovalRun $run The remove; loses what is gone, counts and failures are added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function users(ExampleSetRemovalRun $run): void {
		$removal = new ExampleSetAccountsRemoval(accounts: $this->accounts);
		$run->record['users'] = $removal->removeUsers(users: $run->record['users'], report: $run->report);
	}//end users()

	/**
	 * Delete the OpenRegister organisations the set created.
	 *
	 * The accounts the record held before remove deleted them, and any member that is no account any more, do not
	 * keep an organisation.
	 *
	 * @param ExampleSetRemovalRun $run The remove; counts, organisations kept and failures are added.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function organisations(ExampleSetRemovalRun $run): void {
		$left = [];
		foreach ($run->record['organisations'] as $uuid) {
			if ($this->keepsOrganisation(run: $run, uuid: $uuid) === true) {
				$left[] = $uuid;
			}
		}

		$run->record['organisations'] = $left;
	}//end organisations()

	/**
	 * Delete one organisation the set created; true when it stays (it could not be deleted, has members the set did
	 * not add, or objects still belong to it), which the report names.
	 *
	 * @param ExampleSetRemovalRun $run  The remove; counts, organisations kept and failures are added.
	 * @param string               $uuid The organisation's uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	private function keepsOrganisation(ExampleSetRemovalRun $run, string $uuid): bool {
		$outcome = $this->instance->delete(uuid: $uuid, ignorable: $this->ignorable(accounts: $run->accounts));
		$kept    = (self::KEPT[$outcome] ?? null);
		if ($kept === null) {
			$run->report['removed']['organisations']++;
			return false;
		}

		$run->report[$kept[0]][] = 'OpenRegister organisation '.$uuid.$kept[1];

		return true;
	}//end keepsOrganisation()

	/**
	 * Which members do not keep an organisation: the accounts the record held, and any member that is no account
	 * any more.
	 *
	 * @param array<int, string> $accounts The accounts the record held before remove deleted them.
	 *
	 * @return Closure(string): bool
	 */
	private function ignorable(array $accounts): Closure {
		return fn (string $member): bool => (
			in_array($member, $accounts, true) === true || $this->accounts->userExists(uid: $member) === false
		);
	}//end ignorable()
}//end class
