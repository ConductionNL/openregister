<?php

/**
 * OpenRegister DecisionChangeAudit
 *
 * Writes the audit-trail entry of an entity relation decision change.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;

/**
 * One audit-trail entry per decision-metadata write.
 */
final class DecisionChangeAudit {

	/**
	 * Constructor
	 *
	 * @param RetainedAuditRowInterface $auditTrailMapper Stores the audit entry
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RetainedAuditRowInterface $auditTrailMapper,
	) {
	}//end __construct()

	/**
	 * Emit one audit-trail entry summarising a decision-metadata write.
	 *
	 * The AuditTrail entity's `object`, `objectUuid`, `register`, `schema`
	 * fields are designed around ObjectEntity rows; EntityRelation is a
	 * non-ObjectEntity table, so we set those nullable fields to null and
	 * encode the subject (table + row id) inside the `changed` JSON
	 * payload alongside the per-field diff.
	 *
	 * @param EntityRelation         $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields and the acting user (already resolved to the session user).
	 *
	 * @return void
	 */
	public function emit(EntityRelation $relation, DecisionMetadataChange $change): void {
		$userId = ($change->actingUser?->getUID() ?? 'system');

		$auditTrail = new AuditTrail();
		$auditTrail->setUuid(\Symfony\Component\Uid\Uuid::v4()->toRfc4122());
		$auditTrail->setAction('entity_relation_decision_updated');
		$auditTrail->setUser($userId);
		// ADR-005: actor is the UID only. Display name is PII; do not
		// persist it on entity-relation decision audit entries.
		$auditTrail->setUserName(null);
		$auditTrail->setCreated(new DateTime());
		$auditTrail->setChanged(self::decisionAuditChanged(relation: $relation, change: $change));

		$this->auditTrailMapper->insert($auditTrail);
	}//end emit()

	/**
	 * The `changed` payload of a decision audit entry: the subject (table and row id) and the per-field diff.
	 *
	 * @param EntityRelation         $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields.
	 *
	 * @return array{subjectType: string, subjectId: int, fields: array}
	 */
	private static function decisionAuditChanged(EntityRelation $relation, DecisionMetadataChange $change): array {
		return [
			'subjectType' => 'openregister_entity_relations',
			'subjectId' => (int)$relation->getId(),
			'fields' => $change->changedFields,
		];
	}//end decisionAuditChanged()
}//end class
