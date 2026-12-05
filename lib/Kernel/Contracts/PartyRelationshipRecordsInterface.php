<?php

/**
 * PartyRelationshipRecordsInterface: the relationship records that name one party at one end.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Db\Schema;

/**
 * The relationship records a grant from a relationship reads, for access code to ask.
 */
interface PartyRelationshipRecordsInterface {

	/**
	 * The records of a relationship schema whose property names this party.
	 *
	 * Read as the system: whether a relationship grants access does not depend
	 * on whether the caller may read the relationship record itself. A failure
	 * to read is thrown, so the caller decides what an unanswerable question
	 * means.
	 *
	 * @param Schema $schema    The relationship schema.
	 * @param string $property  The property holding the party reference.
	 * @param string $partyUuid The party.
	 *
	 * @return array<string, array<string, mixed>> Record uuid => the record's data.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function recordsNaming(Schema $schema, string $property, string $partyUuid): array;
}//end interface
