<?php

/**
 * GrantRightsServices: who may manage a definition, and the permission verbs.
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
 * The definition-rights and permission-catalogue services ObjectGrants reads.
 *
 * Split out of GrantServices (unit interfacing: its constructor took five parameters).
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class GrantRightsServices {

	/**
	 * Constructor.
	 *
	 * @param DefinitionWriteRightsInterface $definitionRights Decides who may manage a definition.
	 * @param PermissionCatalogueInterface   $catalogue        The permission verbs.
	 */
	public function __construct(
		public readonly DefinitionWriteRightsInterface $definitionRights,
		public readonly PermissionCatalogueInterface $catalogue,
	) {
	}//end __construct()
}//end class
