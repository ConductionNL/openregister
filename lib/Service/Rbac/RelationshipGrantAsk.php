<?php

/**
 * Who asks for which verb on which record, as a party relationship grant is asked.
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

/**
 * One ask of {@see PartyRelationshipGrantResolver}: the caller, the record and the verb.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class RelationshipGrantAsk {
	/**
	 * Constructor.
	 *
	 * @param string|null $userId     The caller.
	 * @param string|null $objectUuid The record.
	 * @param string      $verb       The verb asked for.
	 */
	public function __construct(
		public readonly ?string $userId,
		public readonly ?string $objectUuid,
		public readonly string $verb,
	) {
	}//end __construct()

	/**
	 * Whether the ask names a caller, a record and a verb a relationship may grant at all.
	 *
	 * @return bool True when a relationship could answer the ask.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function isAskable(): bool {
		return in_array($this->userId, [null, ''], true) === false
			&& in_array($this->objectUuid, [null, ''], true) === false
			&& in_array($this->verb, RelationshipGrantDeclaration::REFUSED_VERBS, true) === false;
	}//end isAskable()
}//end class
