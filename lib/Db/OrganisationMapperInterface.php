<?php

/**
 * OrganisationMapperInterface: the public surface of OrganisationMapper, for callers to type against.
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

/**
 * Every public method of OrganisationMapper, as the union of its role interfaces. Callers depend on
 * this interface or on the role they use, not on the class.
 */
interface OrganisationMapperInterface extends
	OrganisationWritesInterface,
	OrganisationLookupInterface,
	OrganisationListingInterface,
	OrganisationMembershipInterface,
	OrganisationHierarchyInterface
{
}//end interface
