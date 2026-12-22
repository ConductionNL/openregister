<?php

/**
 * OpenRegister ownership caller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Service\SystemOperationContext;

/**
 * Who is acting on an ownership change, and what that caller may do.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipCaller {

	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipGuards  $guards  The acting user and the permission rules.
	 * @param OwnershipSources $sources The principal directory.
	 */
	public function __construct(
		private readonly OwnershipGuards $guards,
		private readonly OwnershipSources $sources,
	) {
	}//end __construct()

	/**
	 * The caller's uid.
	 *
	 * @return string|null The uid, or null when anonymous.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function uid(): ?string {
		return $this->guards->userSession->getUser()?->getUID();
	}//end uid()

	/**
	 * Whether the session caller is an administrator, by Nextcloud's own check.
	 *
	 * Through `IGroupManager::isAdmin()`, so an `admin` group member outside
	 * `allowed_admin_ranges` is not one.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function isAdministrator(): bool {
		return AdministratorCheck::isAdministrator(
			groupManager: $this->sources->directory->groupManager,
			user: $this->guards->userSession->getUser()
		);
	}//end isAdministrator()

	/**
	 * The caller's group ids.
	 *
	 * @return string[] The groups, empty when anonymous.
	 */
	private function groups(): array {
		$user = $this->guards->userSession->getUser();
		if ($user === null) {
			return [];
		}

		return $this->sources->directory->groupManager->getUserGroupIds($user);
	}//end groups()

	/**
	 * Require that the caller administers the instance, or that a trusted system operation runs.
	 *
	 * @throws NotAuthorizedException When they do not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function requireAdmin(): void {
		// A trusted system operation (an install, a repair, an example set's
		// seeding) has no session user and acts for the application itself.
		if ((new SystemOperationContext())->isActive() === true) {
			return;
		}

		if ($this->isAdministrator() === false) {
			throw new NotAuthorizedException(
				message: 'Only an administrator may assign a record to somebody else'
			);
		}
	}//end requireAdmin()

	/**
	 * Whether a user with this uid exists.
	 *
	 * @param string $uid The uid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function userExists(string $uid): bool {
		return $this->sources->directory->userManager->userExists($uid);
	}//end userExists()

	/**
	 * Require that a named new owner is a real user.
	 *
	 * A uid nobody answers to is worse than no owner at all: the record looks
	 * accounted for and reaches nobody.
	 *
	 * @param string $uid The named new owner.
	 *
	 * @throws InvalidArgumentException When no such user exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function requireExistingUser(string $uid): void {
		if ($uid === '' || $this->userExists(uid: $uid) === false) {
			throw new InvalidArgumentException('No such user: ' . $uid);
		}
	}//end requireExistingUser()

	/**
	 * Require that the caller may name the group that owns the record.
	 *
	 * The owner, the owning group and an administrator, as before. Beside them a
	 * holder of the organisation's `grant_manage` special right on this record
	 * ({@see GrantManageGuard}). The owning group reads and changes the
	 * record, so a holder admitted by the special right alone may not name a
	 * group it is in: the right decides who else is let in, never the holder.
	 *
	 * @param ObjectEntity $object The record.
	 * @param string|null  $group  The group being named, or null to take it away.
	 *
	 * @throws NotAuthorizedException When the caller may not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function requireMayNameOwnerGroup(ObjectEntity $object, ?string $group): void {
		$caller     = new GrantCaller(userId: $this->uid(), userGroups: $this->groups());
		$admittedAs = $this->admittedToManage(caller: $caller, object: $object);
		if ($this->guards->grantManage->letsItselfIn(
			admittedAs: $admittedAs,
			caller: $caller,
			principal: new GrantedPrincipal(group: $group)
		) === true
		) {
			throw new NotAuthorizedException(
				message: 'The right to manage grants does not let its holder name its own group as the owner'
			);
		}
	}//end requireMayNameOwnerGroup()

	/**
	 * How the caller is admitted to manage the record's grants; refused when not at all.
	 *
	 * @param GrantCaller  $caller The caller.
	 * @param ObjectEntity $object The record.
	 *
	 * @return string How the caller is admitted.
	 *
	 * @throws NotAuthorizedException When the caller is neither the owner nor an administrator.
	 */
	private function admittedToManage(GrantCaller $caller, ObjectEntity $object): string {
		$admittedAs = $this->guards->grantManage->admittedAs(caller: $caller, object: $object);
		if ($admittedAs === null) {
			throw new NotAuthorizedException(
				message: 'Only the owner or an administrator may change who owns this record'
			);
		}

		return $admittedAs;
	}//end admittedToManage()

}//end class
