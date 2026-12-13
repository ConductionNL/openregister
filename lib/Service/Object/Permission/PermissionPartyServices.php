<?php

/**
 * OpenRegister permission handler party services: role slots, break-glass and relationship grants
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\Permission
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\Permission;

use OCA\OpenRegister\Service\Rbac\BreakGlassService;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver;

/**
 * Permission handler party services: role slots, break-glass and relationship grants.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PermissionPartyServices {
	/**
	 * Bundle the services.
	 *
	 * @param ?PartyRoleSlotResolver          $partyRoleSlots     Who occupies a party role on an object, for a grant to a slot;
	 *                                                            absent means it is resolved from the container, and a slot
	 *                                                            grants nothing when that fails.
	 * @param ?BreakGlassService              $breakGlass         Emergency takes on an object; absent means it is resolved
	 *                                                            from the container, and none admits when that fails.
	 * @param ?PartyRelationshipGrantResolver $relationshipGrants Dated access through a party relationship; absent means
	 *                                                            it is resolved from the container, and none admits when that fails.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		public readonly ?PartyRoleSlotResolver $partyRoleSlots = null,
		public readonly ?BreakGlassService $breakGlass = null,
		public readonly ?PartyRelationshipGrantResolver $relationshipGrants = null,
	) {
	}//end __construct()
}//end class
