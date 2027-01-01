<?php

/**
 * OrganisationMembershipInterface: members and the active organisation of a user.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use Exception;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Adds and removes members, and reads and sets a user's active organisation and its defaults.
 *
 * A role of {@see OrganisationMapperInterface}, which extends it.
 */
interface OrganisationMembershipInterface {

	/**
	 * Add user to organisation by UUID
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string $userId The user ID to add
	 *
	 * @return Organisation The updated organisation
	 *
	 * @throws DoesNotExistException If organisation not found
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function addUserToOrganisation(string $organisationUuid, string $userId): Organisation;

	/**
	 * Remove user from organisation by UUID
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string $userId The user ID to remove
	 *
	 * @return Organisation The updated organisation
	 *
	 * @throws DoesNotExistException If organisation not found
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	public function removeUserFromOrganisation(string $organisationUuid, string $userId): Organisation;

	/**
	 * Get active organisation UUID for a user from preferences
	 *
	 * This retrieves the user's currently active organisation from user preferences.
	 * Returns null if no active organisation is set.
	 *
	 * @param string $userId The user ID
	 *
	 * @return string|null The active organisation UUID or null
	 */
	public function getActiveOrganisationUuidForUser(string $userId): ?string;

	/**
	 * Get active organisation with fallback to default and set on session
	 *
	 * This method retrieves the active organisation for a user from preferences.
	 * If no active organisation is set, it falls back to the default organisation
	 * from configuration and sets it as the active organisation in preferences.
	 *
	 * This consolidates the logic of getting an organisation UUID with proper fallbacks,
	 * ensuring users always have an organisation context.
	 *
	 * @param string $userId The user ID
	 *
	 * @return string|null The organisation UUID (active or default) or null if neither exists
	 */
	public function getActiveOrganisationWithFallback(string $userId): ?string;

	/**
	 * Set active organisation for a user in preferences
	 *
	 * @param string $userId The user ID
	 * @param string $organisationUuid The organisation UUID to set as active
	 *
	 * @return void
	 *
	 * @throws Exception If the database operation fails
	 */
	public function setActiveOrganisationForUser(string $userId, string $organisationUuid): void;

	/**
	 * Whether entity-level RBAC enforcement is switched on for this instance.
	 *
	 * Lives here rather than in MultiTenancyTrait because the trait must not
	 * read `$this->appConfig`: it does not declare the property, and five of the
	 * twelve classes using it (Agent, Application, Configuration, Endpoint and
	 * Mapping mappers) do not declare it either. Reading it there is precisely
	 * the defect this whole change exists to fix — a property nothing supplies —
	 * and phpstan caught me doing it. OrganisationMapper already holds
	 * `IAppConfig`, and every class using the trait already holds this mapper,
	 * so the question gets one home instead of five new constructor arguments.
	 *
	 * Defaults to OFF, and only the exact string `enabled` turns it on: an unset
	 * or malformed value must keep today's behaviour rather than enable, by
	 * accident, a control that is known to break sharing until every
	 * organisation's `authorization` has been audited. See openregister#2833.
	 *
	 * @return bool True when the check should be enforced.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function isEntityRbacEnforcementEnabled(): bool;

	/**
	 * Get default organisation UUID from configuration
	 *
	 * @return string|null The default organisation UUID or null if not configured
	 */
	public function getDefaultOrganisationFromConfig(): ?string;
}//end interface
