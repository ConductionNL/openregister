<?php

/**
 * Where a party relationship grant is read from: the declaring schemas, the relationship records and who acts for a party.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;

/**
 * The readers {@see PartyRelationshipGrantResolver} walks its chain through.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class PartyRelationshipSources {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface             $schemas       Finds the schemas declaring relationship grants.
	 * @param PartyRelationshipRecordsInterface $relationships The relationship records naming a party, and the parties of a record.
	 * @param PartyRoleSlotResolver             $roles         Who acts for a party: the roles a user holds on its record.
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemas,
		public readonly PartyRelationshipRecordsInterface $relationships,
		public readonly PartyRoleSlotResolver $roles,
	) {
	}//end __construct()
}//end class
