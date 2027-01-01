<?php

/**
 * OrganisationAccessInterface: whether a user may reach, is a member of or administers an organisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Organisation;

/**
 * Whether a user may reach, is a member of or administers an organisation.
 *
 * A role of OrganisationServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface OrganisationAccessInterface {

	/**
	 * Check if current user has access to an organisation
	 *
	 * @param string $organisationUuid The organisation UUID to check
	 *
	 * @return bool True if user has access
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function hasAccessToOrganisation(string $organisationUuid): bool;

	/**
	 * Check whether a named user has access to an organisation (administrator or member).
	 *
	 * @param string $organisationUuid The organisation UUID to check.
	 * @param string $userId           The user to check.
	 *
	 * @return bool True when the user is an administrator or a member of the organisation.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	public function userHasAccessToOrganisation(string $organisationUuid, string $userId): bool;

	/**
	 * Check whether a named user is on an organisation's own member list (no administrator pass).
	 *
	 * @param string $organisationUuid The organisation UUID to check.
	 * @param string $userId           The user to check.
	 *
	 * @return bool True only when the organisation lists the user as a member.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-background-acting-user-resolution
	 */
	public function isMemberOfOrganisation(string $organisationUuid, string $userId): bool;

	/**
	 * The organisations a user may manage shared resources for.
	 *
	 * @param string $userId The user.
	 *
	 * @return Organisation[] The organisations.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	public function getManageableOrganisations(string $userId): array;

	/**
	 * Whether a user administers an organisation (may manage its shared resources).
	 *
	 * Owner-level authority: a Nextcloud administrator, or the organisation's
	 * `owner`. This is the gate for creating, updating, or deleting an
	 * organisation-scoped credential (credential-broker-organisation-scope D4).
	 *
	 * follow-up: OpenRegister exposes only owner-level organisation authority
	 * today (the `owner` field). When finer organisation roles land (an
	 * administrators list / an authorization "admin" group), widen this check to
	 * honour them — see the change's Follow-ups.
	 *
	 * @param string $organisationUuid The organisation UUID.
	 * @param string|null $userId The user id to test, or null for the current session user.
	 *
	 * @return bool True when the user is an org owner or a Nextcloud admin.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function isOrganisationAdmin(string $organisationUuid, ?string $userId = null): bool;
}//end interface
