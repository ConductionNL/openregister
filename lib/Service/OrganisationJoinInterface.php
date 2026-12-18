<?php

/**
 * OrganisationJoinInterface: joining, leaving and creating an organisation.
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

use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCA\OpenRegister\Service\Organisation\NewOrganisation;

/**
 * Joining, leaving and creating an organisation.
 *
 * A role of OrganisationServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface OrganisationJoinInterface {

	/**
	 * Add a user to an organisation
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string|null $targetUserId Optional user ID to add. If null, current user is added.
	 *
	 * @return true True if successfully added
	 *
	 * @throws Exception If organisation not found, user not logged in, or target user does not exist
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function joinOrganisation(string $organisationUuid, ?string $targetUserId = null): bool;

	/**
	 * Remove current user or specified user from an organisation
	 *
	 * @param string $organisationUuid The organisation UUID
	 * @param string|null $targetUserId Optional user ID to remove. If null, current user is removed.
	 *
	 * @return true True if successfully removed
	 *
	 * @throws Exception If organisation not found, user not logged in, or trying to leave last organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function leaveOrganisation(string $organisationUuid, ?string $targetUserId = null): bool;

	/**
	 * Create a new organisation
	 *
	 * @param NewOrganisation $details        The name, description and optional UUID.
	 * @param bool            $addCurrentUser Whether to add current user as owner and member
	 *
	 * @return Organisation The created organisation
	 *
	 * @throws OrganisationSlugConflictException If another organisation holds the slug the name gives
	 * @throws Exception                         If user not logged in or organisation creation fails
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)         Uuid::isValid is standard Symfony UID pattern
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)  Boolean flag controls whether to add current user to organisation
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Organisation creation requires multiple validation steps
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function createOrganisation(NewOrganisation $details, bool $addCurrentUser = true): Organisation;
}//end interface
