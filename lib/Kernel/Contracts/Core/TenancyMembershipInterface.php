<?php

/**
 * Whether a given user is a member or admin of an organisation, and which ones they manage.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Whether a given user is a member or admin of an organisation, and which ones they manage.
 *
 * One role of TenancyInterface: a caller that needs only this role types against it.
 */
interface TenancyMembershipInterface {
	/**
	 * Whether a user (the current one when null) administers an organisation.
	 *
	 * @param string      $organisationUuid The organisation.
	 * @param string|null $userId           The user, or null for the current one.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isOrganisationAdmin(string $organisationUuid, ?string $userId=null): bool;

	/**
	 * Whether a named user has access to an organisation (administrator or member).
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function userHasAccessToOrganisation(string $organisationUuid, string $userId): bool;

	/**
	 * The organisations a user may manage.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getManageableOrganisations(string $userId): array;

	/**
	 * Whether a named user is on an organisation's own member list (no administrator pass).
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isMemberOfOrganisation(string $organisationUuid, string $userId): bool;
}//end interface
