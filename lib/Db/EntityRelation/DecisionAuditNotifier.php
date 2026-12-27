<?php

/**
 * OpenRegister DecisionAuditNotifier
 *
 * Records and announces a stored decision-metadata change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\EntityRelation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\EntityRelation;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\DecisionMetadataChange;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;

/**
 * Writes the audit entry of a decision-metadata change, tells listeners, and logs failures.
 */
class DecisionAuditNotifier {

	/**
	 * Constructor.
	 *
	 * @param RetainedAuditRowInterface $auditTrailMapper Core's audit-row port.
	 * @param array                     $sinks            The `events` (RecordEventsInterface) and `logger` (LoggerInterface).
	 */
	public function __construct(
		private readonly RetainedAuditRowInterface $auditTrailMapper,
		private readonly array $sinks,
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
	 * @param DecisionMetadataChange $change   The changed fields and the acting user.
	 *
	 * @return void
	 */
	public function audit(EntityRelation $relation, DecisionMetadataChange $change): void {
		$this->auditTrailMapper->insert($this->entry(relation: $relation, change: $change));
	}//end audit()

	/**
	 * Build the audit-trail entry for one decision-metadata write.
	 *
	 * @param EntityRelation         $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields and the acting user.
	 *
	 * @return AuditTrail The entry, not yet stored.
	 */
	private function entry(EntityRelation $relation, DecisionMetadataChange $change): AuditTrail {
		$auditTrail = new AuditTrail();
		$auditTrail->setUuid(\Symfony\Component\Uid\Uuid::v4()->toRfc4122());
		$auditTrail->setAction('entity_relation_decision_updated');
		$auditTrail->setUser(($change->actingUser?->getUID() ?? 'system'));
		// ADR-005: actor is the UID only. Display name is PII; do not
		// persist it on entity-relation decision audit entries.
		$auditTrail->setUserName(null);
		$auditTrail->setCreated(new DateTime());
		$subject = ['subjectType' => 'openregister_entity_relations', 'subjectId' => (int)$relation->getId()];
		$auditTrail->setChanged(($subject + ['fields' => $change->changedFields]));
		return $auditTrail;
	}//end entry()

	/**
	 * Tell listeners a relation's decision metadata changed.
	 *
	 * A dispatch or listener failure MUST NOT roll back the persisted change: it
	 * is logged and the write stands, same contract as audit.
	 *
	 * @param EntityRelation         $relation The stored relation.
	 * @param DecisionMetadataChange $change   The change that was stored.
	 *
	 * @return void
	 */
	public function notify(EntityRelation $relation, DecisionMetadataChange $change): void {
		try {
			$this->sinks['events']->entityRelationDecisionUpdated(
				update: new RelationDecisionUpdate(relation: $relation, changedFields: $change->changedFields, actingUser: $change->actingUser)
			);
		} catch (\Throwable $dispatchError) {
			$message = '[EntityRelationMapper] Failed to dispatch EntityRelationDecisionUpdatedEvent';
			$this->failed(message: $message, context: $this->contextOf(change: $change, error: $dispatchError));
		}
	}//end notify()

	/**
	 * Log a failed decision-metadata write, rolled back.
	 *
	 * @param DecisionMetadataChange $change The change being stored.
	 * @param \Throwable             $error  The failure.
	 *
	 * @return void
	 */
	public function writeFailed(DecisionMetadataChange $change, \Throwable $error): void {
		$message = '[EntityRelationMapper] Transactional decision-metadata write failed, rolled back';
		$this->failed(message: $message, context: $this->contextOf(change: $change, error: $error));
	}//end writeFailed()

	/**
	 * Log an error with its context.
	 *
	 * @param string $message The log message.
	 * @param array  $context The log context.
	 *
	 * @return void
	 */
	private function failed(string $message, array $context): void {
		$this->sinks['logger']->error(message: $message, context: $context);
	}//end failed()

	/**
	 * The log context of a failure: the relation, the changed keys and the error message.
	 *
	 * @param DecisionMetadataChange $change The change being stored.
	 * @param \Throwable             $error  The failure.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function contextOf(DecisionMetadataChange $change, \Throwable $error): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'relation_id' => (int)$change->relation->getId(),
			'changedKeys' => array_keys($change->changedFields),
			'error' => $error->getMessage(),
		];
	}//end contextOf()
}//end class
