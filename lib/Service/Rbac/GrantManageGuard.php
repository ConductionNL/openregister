<?php

/**
 * Decides who may manage the grants and the owning group of one record.
 *
 * The owner, the owning group and an administrator, through the same resolver
 * the read side uses. Beside them a holder of the organisation's special right
 * `grant_manage` on the record ({@see OrganisationSpecialRights}).
 *
 * WHY IT IS NOT INSIDE `ObjectScopeResolver::admitsUnconditionally()`. That
 * method also decides who reads and changes the record, and the special right
 * opens neither. So the two questions are asked here, side by side, and the
 * answer says WHICH of them admitted the caller: a caller admitted by the
 * special right alone is held to one more rule, that it may not let itself in.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The one answer to "may this caller manage this record's grants, and as what".
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
class GrantManageGuard {

	/**
	 * Admitted as the owner, a member of the owning group or an administrator.
	 *
	 * @var string
	 */
	public const AS_OWNER = 'owner';

	/**
	 * Admitted by the special right alone.
	 *
	 * @var string
	 */
	public const AS_HOLDER = 'special-right';

	/**
	 * Constructor.
	 *
	 * @param ObjectScopeResolverInterface $scopeResolver The one definition of who is admitted unconditionally.
	 * @param OrganisationSpecialRights $specialRights Reads the special right from the record's organisation.
	 */
	public function __construct(
		private readonly ObjectScopeResolverInterface $scopeResolver,
		private readonly OrganisationSpecialRights $specialRights,
	) {
	}//end __construct()

	/**
	 * As what a caller may manage a record's grants, or null when it may not.
	 *
	 * @param GrantCaller  $caller The caller, null when anonymous, and its group ids.
	 * @param ObjectEntity $object The record.
	 *
	 * @return string|null AS_OWNER, AS_HOLDER, or null for a caller who is refused.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function admittedAs(GrantCaller $caller, ObjectEntity $object): ?string {
		if ($this->ownerAdmits(caller: $caller, object: $object) === true) {
			return self::AS_OWNER;
		}

		if ($this->holdsRight(caller: $caller, object: $object) === true) {
			return self::AS_HOLDER;
		}

		return null;
	}//end admittedAs()

	/**
	 * Whether the caller is admitted unconditionally: the owner, a member of the owning group or an administrator.
	 *
	 * @param GrantCaller  $caller The caller and its group ids.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when the scope resolver admits the caller.
	 */
	private function ownerAdmits(GrantCaller $caller, ObjectEntity $object): bool {
		return $this->scopeResolver->admitsUnconditionally(
			userId: $caller->userId,
			userGroups: $caller->userGroups,
			objectOwner: $object->getOwner(),
			authorization: $object->getAuthorization()
		) === true;
	}//end ownerAdmits()

	/**
	 * Whether a signed-in caller holds the grant-manage special right on the record's organisation.
	 *
	 * @param GrantCaller  $caller The caller and its group ids.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when the caller holds the right.
	 */
	private function holdsRight(GrantCaller $caller, ObjectEntity $object): bool {
		return $caller->userId !== null
			&& $this->specialRights->holdsOn(
				right: OrganisationSpecialRights::GRANT_MANAGE,
				userGroups: $caller->userGroups,
				object: $object
			) === true;
	}//end holdsRight()

	/**
	 * Whether a holder of the special right is trying to let itself in.
	 *
	 * An owner or an administrator may name themselves; they are admitted to
	 * the record anyway. A caller admitted by the special right alone is not,
	 * and a grant to its own account or to a group it is in would make the
	 * right a read by one extra call.
	 *
	 * @param string|null $admittedAs What {@see admittedAs()} answered.
	 * @param GrantCaller $caller The caller and its group ids.
	 * @param GrantedPrincipal $principal The user, group or remote principal being let in.
	 *
	 * @return bool True when the request must be refused.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function letsItselfIn(?string $admittedAs, GrantCaller $caller, GrantedPrincipal $principal): bool {
		return $admittedAs === self::AS_HOLDER
			&& $this->namesCaller(caller: $caller, principal: $principal) === true;
	}//end letsItselfIn()

	/**
	 * Whether a principal is the caller itself: a remote principal, its own account or a group it is in.
	 *
	 * @param GrantCaller      $caller    The caller and its group ids.
	 * @param GrantedPrincipal $principal The user, group or remote principal being let in.
	 *
	 * @return bool True when the principal lets the caller in.
	 */
	private function namesCaller(GrantCaller $caller, GrantedPrincipal $principal): bool {
		if ($principal->remote !== null) {
			return true;
		}

		if ($principal->user !== null && $principal->user === $caller->userId) {
			return true;
		}

		return ($principal->group !== null && in_array(needle: $principal->group, haystack: $caller->userGroups, strict: true) === true);
	}//end namesCaller()
}//end class
