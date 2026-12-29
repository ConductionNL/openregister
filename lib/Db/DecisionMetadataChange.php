<?php

/**
 * DecisionMetadataChange
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCP\IUser;
use Symfony\Component\Uid\Uuid;

/**
 * One change to the decision metadata of an entity relation, as it is stored,
 * audited and announced (ADR-011 Rule 2). It never leaves EntityRelationMapper and its
 * EntityRelationDecisionWriter.
 *
 * @spec exclude ADR-011 parameter object of EntityRelationMapper::updateDecisionMetadata(), not a capability of its own
 */
final class DecisionMetadataChange {

	/**
	 * Constructor
	 *
	 * @param EntityRelation                                     $relation      The relation, with the new values applied.
	 * @param array<string, array{previous: mixed, new: mixed}> $changedFields Only the fields that changed.
	 * @param IUser|null                                         $actingUser    The acting user, or null for the system.
	 */
	public function __construct(
		public readonly EntityRelation $relation,
		public readonly array $changedFields,
		public readonly ?IUser $actingUser,
	) {
	}//end __construct()

	/**
	 * The audit-trail entry that records this change.
	 *
	 * The AuditTrail entity's `object`, `objectUuid`, `register`, `schema`
	 * fields are designed around ObjectEntity rows; EntityRelation is a
	 * non-ObjectEntity table, so those nullable fields stay null and the
	 * subject (table + row id) is encoded inside the `changed` payload
	 * alongside the per-field diff.
	 *
	 * @param array<string, mixed> $changed The `changed` payload: the subject and the per-field diff.
	 *
	 * @return AuditTrail The entry, not yet stored.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function auditEntry(array $changed): AuditTrail {
		$auditTrail = new AuditTrail();
		$auditTrail->setUuid(Uuid::v4()->toRfc4122());
		$auditTrail->setAction('entity_relation_decision_updated');
		$auditTrail->setUser($this->actingUser?->getUID() ?? 'system');
		// ADR-005: actor is the UID only. Display name is PII; do not
		// persist it on entity-relation decision audit entries.
		$auditTrail->setUserName(null);
		$auditTrail->setCreated(new DateTime());
		$auditTrail->setChanged($changed);

		return $auditTrail;
	}//end auditEntry()
}//end class
