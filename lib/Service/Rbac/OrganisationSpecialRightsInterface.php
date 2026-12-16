<?php

/**
 * OrganisationSpecialRightsInterface: the special-right names, the read and the in-process writer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The methods of OrganisationSpecialRights that callers outside its component use.
 * Callers depend on this interface, not on the class. It keeps the whole contract by
 * extending its roles: the right names and sets, the checks and the grants.
 */
interface OrganisationSpecialRightsInterface extends
	OrganisationSpecialRightSetsInterface,
	OrganisationSpecialRightChecksInterface,
	OrganisationSpecialRightGrantsInterface {
}//end interface
