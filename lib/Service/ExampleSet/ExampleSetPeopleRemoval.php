<?php

/**
 * OpenRegister Example Set People Removal
 *
 * The part of removing an example set that takes out what it made of people:
 * the sub-admins and members it added to groups, the groups and accounts it
 * created, and the organisations it created.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ExampleOrganisationsInterface;
use Closure;

/**
 * Removes the memberships, groups, accounts and organisations an example set made.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */
final class ExampleSetPeopleRemoval {

	/**
	 * The delete outcomes that keep an organisation: the report section it is named in, and why.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const KEPT_ORGANISATION = [
		ExampleOrganisationsInterface::FAILED => ['failed', ''],
		ExampleOrganisationsInterface::LEFT   => ['left', ', which has members the set did not add'],
		ExampleOrganisationsInterface::IN_USE => ['left', ', which objects the set did not remove still belong to'],
	];

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAccounts $accounts Accounts and groups.
	 * @param ExampleOrganisationsInterface $instance Deletes an organisation the set created.
	 * @param ExampleSetRecord   $record   What the install made; written after each step.
	 */
	public function __construct(
		private readonly ExampleSetAccounts $accounts,
		private readonly ExampleOrganisationsInterface $instance,
		private readonly ExampleSetRecord $record,
	) {
	}//end __construct()

	/**
	 * Take the sub-admins and the members the set added out of their groups, and keep the record.
	 *
	 * @param ExampleSetRemovalRun $run The remove; loses what was taken out, counts and failures are added.
	 *
	 * @return void
	 */
	public function removeMemberships(ExampleSetRemovalRun $run): void {
		$removal = new ExampleSetAccountsRemoval(accounts: $this->accounts);
		$run->record['subAdmins']   = $removal->removeSubAdmins(pairs: $run->record['subAdmins'], report: $run->report);
		$run->record['memberships'] = $removal->removeMembers(pairs: $run->record['memberships'], report: $run->report);
		$this->written(run: $run);
	}//end removeMemberships()

	/**
	 * Delete the OpenRegister organisations the set created.
	 *
	 * The accounts the record held before remove deleted them, and any member that is no account any more, do not
	 * keep an organisation.
	 *
	 * @param ExampleSetRemovalRun $run The remove; counts, organisations kept and failures are added.
	 *
	 * @return void
	 */
	public function removeOrganisations(ExampleSetRemovalRun $run): void {
		$left = [];
		foreach ($run->record['organisations'] as $uuid) {
			if ($this->keepsOrganisation(run: $run, uuid: $uuid) === true) {
				$left[] = $uuid;
			}
		}

		$run->record['organisations'] = $left;
		$this->written(run: $run);
	}//end removeOrganisations()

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
		$kept    = (self::KEPT_ORGANISATION[$outcome] ?? null);
		if ($kept === null) {
			$run->report['removed']['organisations']++;
			return false;
		}

		[$section, $reason] = $kept;
		$run->report[$section][] = 'OpenRegister organisation '.$uuid.$reason;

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

	/**
	 * Delete created groups and created accounts; forget adopted accounts.
	 *
	 * @param ExampleSetRemovalRun $run The remove; loses what is gone, counts and failures are added.
	 *
	 * @return void
	 */
	public function removeGroupsAndAccounts(ExampleSetRemovalRun $run): void {
		$removal = new ExampleSetAccountsRemoval(accounts: $this->accounts);
		$run->record['groupNames'] = $removal->restoreGroupNames(names: $run->record['groupNames']);
		$run->record['groups']     = $removal->deleteGroups(groups: $run->record['groups'], report: $run->report);
		$this->written(run: $run);

		$run->record['users'] = $removal->removeUsers(users: $run->record['users'], report: $run->report);
	}//end removeGroupsAndAccounts()

	/**
	 * Write the record as the run holds it now.
	 *
	 * @param ExampleSetRemovalRun $run The remove.
	 *
	 * @return void
	 */
	private function written(ExampleSetRemovalRun $run): void {
		$this->record->write(set: $run->set, record: $run->record);
	}//end written()
}//end class
