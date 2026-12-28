<?php

/**
 * OpenRegister Example Set Profiles
 *
 * What a staff list shows of a cast person beyond their name and e-mail: the
 * profile headline (their function) and role, an absence (the dav app's out
 * of office, Nextcloud 28 and later) and a user status with a message. Each
 * is written on an account the set created, at every install, so a changed
 * cast reaches an instance that already has the account. A part whose app
 * is missing is skipped and named, never fatal.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-person-may-carry-a-function-a-role-an-absence-and-a-status
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use DateTimeImmutable;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Writes the profile, absence and status of a cast person's account.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-person-may-carry-a-function-a-role-an-absence-and-a-status
 */
class ExampleSetProfiles {

	/**
	 * The dav app's absence service (out of office).
	 */
	private const ABSENCE_SERVICE = 'OCA\DAV\Service\AbsenceService';

	/**
	 * The user_status app's status service.
	 */
	private const STATUS_SERVICE = 'OCA\UserStatus\Service\StatusService';

	/**
	 * The accounts.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $users;

	/**
	 * Hands out the other app's services.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAppReach $reach    The accounts, and the absence and status services when their apps are there.
	 * @param IAccountManager    $profiles The profile properties.
	 */
	public function __construct(
		ExampleSetAppReach $reach,
		private readonly IAccountManager $profiles,
	) {
		$this->users     = $reach->users;
		$this->container = $reach->container;
	}//end __construct()

	/**
	 * What of a person's profile is to be written, with absence days resolved against the install day.
	 *
	 * @param array<string, mixed> $person The cast person.
	 * @param DateTimeImmutable    $today  The install day.
	 *
	 * @return array{headline: string, role: string, organisation: string, absence: array<string, string>|null, status: array<string, mixed>|null}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-person-may-carry-a-function-a-role-an-absence-and-a-status
	 */
	public function fromPerson(array $person, DateTimeImmutable $today): array {
		return [
			'headline'     => (string) ($person['function'] ?? ''),
			'role'         => self::rolesOf(person: $person),
			'organisation' => (string) ($person['department'] ?? ''),
			'absence'      => self::absenceOf(person: $person, today: $today),
			'status'       => self::statusOf(person: $person, today: $today),
		];
	}//end fromPerson()

	/**
	 * The person's roles, joined when there are several.
	 *
	 * @param array<string, mixed> $person The cast person.
	 *
	 * @return string The roles.
	 */
	private static function rolesOf(array $person): string {
		$roles = ($person['roles'] ?? '');
		if (is_array($roles) === true) {
			$roles = implode(', ', $roles);
		}

		return (string) $roles;
	}//end rolesOf()

	/**
	 * The person's absence with its days resolved against the install day, or null when none is cast.
	 *
	 * @param array<string, mixed> $person The cast person.
	 * @param DateTimeImmutable    $today  The install day.
	 *
	 * @return array<string, string>|null The absence.
	 */
	private static function absenceOf(array $person, DateTimeImmutable $today): ?array {
		if (is_array($person['absence'] ?? null) === false) {
			return null;
		}

		$from  = (int) ($person['absence']['fromDay'] ?? 0);
		$until = (int) ($person['absence']['untilDay'] ?? 0);
		return [
			'firstDay' => $today->modify(sprintf('%+d days', $from))->format('Y-m-d'),
			'lastDay'  => $today->modify(sprintf('%+d days', $until))->format('Y-m-d'),
			'status'   => (string) ($person['absence']['status'] ?? ''),
			'message'  => (string) ($person['absence']['message'] ?? ''),
		];
	}//end absenceOf()

	/**
	 * The person's status, or null when none is cast.
	 *
	 * Nextcloud takes an online status whose time stamp is older than fifteen minutes for presence that went stale,
	 * and shows it as offline. A cast status describes the person's day, not a live session, so it is stamped at
	 * the start of the day after tomorrow: it holds through the install day and the next, and every install or daily
	 * refresh stamps it again.
	 *
	 * @param array<string, mixed> $person The cast person.
	 * @param DateTimeImmutable    $today  The install day.
	 *
	 * @return array{status: string, message: string, icon: string, stampedAt: int}|null The status.
	 */
	private static function statusOf(array $person, DateTimeImmutable $today): ?array {
		if (is_array($person['status'] ?? null) === false) {
			return null;
		}

		return [
			'status'    => (string) ($person['status']['status'] ?? 'online'),
			'message'   => (string) ($person['status']['message'] ?? ''),
			'icon'      => (string) ($person['status']['icon'] ?? ''),
			'stampedAt' => $today->modify('+2 days')->getTimestamp(),
		];
	}//end statusOf()

	/**
	 * Write a profile on an account; the reasons a part was not written, empty when all were.
	 *
	 * @param string               $uid     The account.
	 * @param array<string, mixed> $profile What to write, as fromPerson() gives it.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-person-may-carry-a-function-a-role-an-absence-and-a-status
	 */
	public function apply(string $uid, array $profile): array {
		$user = $this->users->get($uid);
		if ($user === null) {
			return ['account '.$uid.' is not there'];
		}

		return array_values(
			array_filter(
				[
					$this->writeProperties(user: $user, profile: $profile),
					$this->writeAbsence(user: $user, absence: $profile['absence']),
					$this->writeStatus(uid: $uid, status: $profile['status']),
				]
			)
		);
	}//end apply()

	/**
	 * Give an account the set adopted the function and role it lacks; a value it holds is never touched.
	 *
	 * Absence and status are a person's own day, not missing fields, so an adopted account keeps them as they are.
	 *
	 * @param string               $uid     The account.
	 * @param array<string, mixed> $profile What the cast declares, as fromPerson() gives it.
	 *
	 * @return array<int, string> Why a part was not written; empty when all were.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-adopted-account-gains-the-profile-fields-it-lacks
	 */
	public function fillMissing(string $uid, array $profile): array {
		$user = $this->users->get($uid);
		if ($user === null) {
			return ['account '.$uid.' is not there'];
		}

		try {
			$account = $this->profiles->getAccount($user);
			$this->fillIn(account: $account, missing: $this->missing(account: $account, profile: $profile));
		} catch (Throwable $e) {
			return ['profile of '.$uid.': '.$e->getMessage()];
		}

		return [];
	}//end fillMissing()

	/**
	 * The declared headline, role and organisation the account holds empty.
	 *
	 * @param IAccount             $account The account's profile.
	 * @param array<string, mixed> $profile What the cast declares.
	 *
	 * @return array<string, string> The values to write, by property name.
	 */
	private function missing(IAccount $account, array $profile): array {
		$missing = [];
		foreach ($this->propertyValues(profile: $profile) as $name => $value) {
			if ($value !== '' && trim((string) $account->getProperty($name)->getValue()) === '') {
				$missing[$name] = $value;
			}
		}

		return $missing;
	}//end missing()

	/**
	 * Write the missing values on the account and store it; nothing at all when none is missing.
	 *
	 * @param IAccount              $account The account's profile.
	 * @param array<string, string> $missing The values to write, by property name.
	 *
	 * @return void
	 */
	private function fillIn(IAccount $account, array $missing): void {
		if ($missing === []) {
			return;
		}

		foreach ($missing as $name => $value) {
			$account->setProperty($name, $value, IAccountManager::SCOPE_LOCAL, IAccountManager::NOT_VERIFIED);
		}

		$this->profiles->updateAccount($account);
	}//end fillIn()

	/**
	 * The profile properties a cast person fills: function as headline, roles
	 * as role, department as organisation.
	 *
	 * @param array<string, mixed> $profile The profile, as fromPerson() gives it.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-person-may-carry-a-function-a-role-an-absence-and-a-status
	 */
	private function propertyValues(array $profile): array {
		return [
			IAccountManager::PROPERTY_HEADLINE     => (string) ($profile['headline'] ?? ''),
			IAccountManager::PROPERTY_ROLE         => (string) ($profile['role'] ?? ''),
			IAccountManager::PROPERTY_ORGANISATION => (string) ($profile['organisation'] ?? ''),
		];
	}//end propertyValues()

	/**
	 * Write the headline, role and organisation; '' when written or when there is nothing to write.
	 *
	 * @param IUser                $user    The account.
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string
	 */
	private function writeProperties(IUser $user, array $profile): string {
		if (array_filter($this->propertyValues(profile: $profile)) === []) {
			return '';
		}

		try {
			$this->storeProperties(user: $user, profile: $profile);
		} catch (Throwable $e) {
			return 'profile of '.$user->getUID().': '.$e->getMessage();
		}

		return '';
	}//end writeProperties()

	/**
	 * Set every non-empty headline, role and organisation on the account and save it.
	 *
	 * @param IUser                $user    The account.
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return void
	 */
	private function storeProperties(IUser $user, array $profile): void {
		$account = $this->profiles->getAccount($user);
		foreach ($this->propertyValues(profile: $profile) as $name => $value) {
			if ($value !== '') {
				$account->setProperty($name, $value, IAccountManager::SCOPE_LOCAL, IAccountManager::NOT_VERIFIED);
			}
		}

		$this->profiles->updateAccount($account);
	}//end storeProperties()

	/**
	 * Write the absence; '' when written or when there is none.
	 *
	 * @param IUser                      $user    The account.
	 * @param array<string, string>|null $absence The absence.
	 *
	 * @return string
	 */
	private function writeAbsence(IUser $user, ?array $absence): string {
		if ($absence === null) {
			return '';
		}

		try {
			$this->storeAbsence(user: $user, absence: $absence);
		} catch (Throwable $e) {
			return 'absence of '.$user->getUID().': '.$e->getMessage();
		}

		return '';
	}//end writeAbsence()

	/**
	 * Create or update the account's absence through the absence service.
	 *
	 * @param IUser                 $user    The account.
	 * @param array<string, string> $absence The absence: firstDay, lastDay, status and message.
	 *
	 * @return void
	 */
	private function storeAbsence(IUser $user, array $absence): void {
		$this->container->get(self::ABSENCE_SERVICE)->createOrUpdateAbsence(
			$user,
			$absence['firstDay'],
			$absence['lastDay'],
			$absence['status'],
			$absence['message']
		);
	}//end storeAbsence()

	/**
	 * Write the status and its message; '' when written or when there is none.
	 *
	 * The status is stamped with its `stampedAt` (see statusOf()), else now.
	 *
	 * @param string                    $uid    The account.
	 * @param array<string, mixed>|null $status The status.
	 *
	 * @return string
	 */
	private function writeStatus(string $uid, array|null $status): string {
		if ($status === null) {
			return '';
		}

		try {
			$this->storeStatus(uid: $uid, status: $status);
		} catch (Throwable $e) {
			return 'status of '.$uid.': '.$e->getMessage();
		}

		return '';
	}//end writeStatus()

	/**
	 * Set the status, stamped with its `stampedAt` or else now, then its message when it has one.
	 *
	 * @param string               $uid    The account.
	 * @param array<string, mixed> $status The status.
	 *
	 * @return void
	 */
	private function storeStatus(string $uid, array $status): void {
		$stampedAt = null;
		if (isset($status['stampedAt']) === true) {
			$stampedAt = (int) $status['stampedAt'];
		}

		$service = $this->container->get(self::STATUS_SERVICE);
		$service->setStatus($uid, $status['status'], $stampedAt, true);
		if ($status['message'] !== '') {
			$service->setCustomMessage($uid, $this->icon(status: $status), (string) $status['message'], null);
		}
	}//end storeStatus()

	/**
	 * The status message's icon, or null when it has none.
	 *
	 * @param array<string, mixed> $status The status.
	 *
	 * @return string|null
	 */
	private function icon(array $status): ?string {
		if ($status['icon'] !== '') {
			return (string) $status['icon'];
		}

		return null;
	}//end icon()
}//end class
