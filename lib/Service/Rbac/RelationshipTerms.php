<?php

/**
 * The type and the period of one party relationship.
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
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * What kind of relationship a record holds and the days it runs: the part of a
 * {@see PartyRelationship} that is not one of its two ends.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final readonly class RelationshipTerms {
	/**
	 * Constructor.
	 *
	 * @param string      $type  The relationship type.
	 * @param string|null $start First day, `Y-m-d`, or null for an open start.
	 * @param string|null $end   Last day, `Y-m-d`, or null for an open end.
	 */
	public function __construct(
		public string $type,
		public ?string $start = null,
		public ?string $end = null,
	) {
	}//end __construct()
}//end class
