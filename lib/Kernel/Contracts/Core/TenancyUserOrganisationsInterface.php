<?php

/**
 * The organisations the signed-in user belongs to.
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

use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;

/**
 * The organisations the signed-in user belongs to.
 *
 * Core's organisation service implements it; a caller outside Core that only
 * lists the user's organisations types against this port instead of the
 * service's own interface.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface TenancyUserOrganisationsInterface {
	/**
	 * The organisations of the current user, from the request cache when it holds them.
	 *
	 * The implementing service keeps its own cache flag for its internal
	 * re-read; a caller of this contract never bypasses the cache.
	 *
	 * @return OrganisationInterface[] The user's organisations.
	 *
	 * @psalm-return list<OrganisationInterface>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getUserOrganisations(): array;
}//end interface
