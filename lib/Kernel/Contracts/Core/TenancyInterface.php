<?php

/**
 * Core port: the active organisation, organisation admins and the tenant lifecycle states.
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
 * What a caller outside Core asks of tenancy (core.md section 3.2).
 *
 * Implemented by Service/OrganisationService with its own methods. The organisations it
 * hands out are the Kernel OrganisationInterface, which Db/Organisation implements. It is the
 * union of its role interfaces; a caller depends on the role it uses.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface TenancyInterface extends
	TenancyActiveOrganisationInterface,
	TenancyMembershipInterface,
	TenancyLookupInterface,
	TenancyStatesInterface {
}//end interface
