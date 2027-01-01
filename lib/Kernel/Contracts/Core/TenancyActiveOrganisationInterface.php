<?php

/**
 * The organisation the current user works in, and whether that user may reach another.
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
 * The organisation the current user works in, and whether that user may reach another.
 *
 * One role of TenancyInterface: a caller that needs only this role types against it.
 */
interface TenancyActiveOrganisationInterface {
	/**
	 * The organisation the current user works in, or null without a user or membership.
	 *
	 * @return OrganisationInterface|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getActiveOrganisation(): ?OrganisationInterface;

	/**
	 * The uuid of the organisation the current user works in, or null without a user or membership.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function activeOrganisationUuid(): ?string;

	/**
	 * Whether the current user has access to an organisation.
	 *
	 * @param string $organisationUuid The organisation.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasAccessToOrganisation(string $organisationUuid): bool;

	/**
	 * The organisation uuid a new entity is stored under: the active organisation, else the default one.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getOrganisationForNewEntity(): ?string;
}//end interface
