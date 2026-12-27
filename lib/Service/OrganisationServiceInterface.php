<?php

/**
 * OrganisationServiceInterface: the public surface of OrganisationService, for callers to type against.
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

use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationSystemUserInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;

/**
 * Every public method of OrganisationService. Callers depend on this interface, not on the class.
 *
 * It includes the Core tenancy port, so a caller handed this interface can hold it as the port.
 *
 * It is the union of TenancyInterface and its roles: a caller that needs one of them types against that role.
 */
interface OrganisationServiceInterface extends
	OrganisationAccessInterface,
	OrganisationActiveContextInterface,
	OrganisationDefaultsInterface,
	OrganisationJoinInterface,
	OrganisationSystemUserInterface,
	TenancyInterface {
}//end interface
