<?php

/**
 * GrantServices: the services ObjectGrants delegates to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The ownership, sharing, grant, definition-rights and catalogue services, in one bag
 * so the facade's constructor stays at two parameters.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class GrantServices {

	/**
	 * Constructor.
	 *
	 * @param ObjectOwnershipServiceInterface    $ownership        Claims and reassigns ownership.
	 * @param ObjectSharingServiceInterface      $sharing          Grants, lists and revokes shares.
	 * @param ObjectGrantResolverInterface       $grants           Decides whether a grant covers an action.
	 * @param DefinitionWriteRightsInterface     $definitionRights Decides who may manage a definition.
	 * @param PermissionCatalogueInterface       $catalogue        The permission verbs.
	 * @param OrganisationSpecialRightsInterface $specialRights    Reads the organisation special rights.
	 */
	public function __construct(
		public readonly ObjectOwnershipServiceInterface $ownership,
		public readonly ObjectSharingServiceInterface $sharing,
		public readonly ObjectGrantResolverInterface $grants,
		public readonly DefinitionWriteRightsInterface $definitionRights,
		public readonly PermissionCatalogueInterface $catalogue,
		public readonly OrganisationSpecialRightsInterface $specialRights,
	) {
	}//end __construct()
}//end class
