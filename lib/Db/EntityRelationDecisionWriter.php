<?php

/**
 * OpenRegister EntityRelationDecisionWriter
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Stores a validated decision-metadata edit on an entity relation: the row
 * update and its audit entry in one transaction, then the event for listeners.
 *
 * Split out of EntityRelationMapper to bring its weighted method count down;
 * the mapper validates the edit and keeps the reads and the decision link.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionWriter {

	/**
	 * The relation row store and the connection whose transaction spans the row and its audit entry.
	 *
	 * @var EntityRelationDecisionStore
	 */
	private readonly EntityRelationDecisionStore $store;

	/**
	 * The audit-row port and the listeners a stored change is told to.
	 *
	 * @var EntityRelationDecisionNotices
	 */
	private readonly EntityRelationDecisionNotices $notices;

	/**
	 * Applies the edit's fields to the relation; stateless, so the writer builds it.
	 *
	 * @var EntityRelationDecisionRules
	 */
	private readonly EntityRelationDecisionRules $decisionRules;

	/**
	 * Constructor.
	 *
	 * @param EntityRelationDecisionStore   $store       The relation row store and its connection.
	 * @param EntityRelationDecisionNotices $notices     The audit-row port and the event recorder.
	 * @param IUserSession                  $userSession Session user lookup for the audit-trail actor.
	 * @param LoggerInterface               $logger      Structured log sink.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		EntityRelationDecisionStore $store,
		EntityRelationDecisionNotices $notices,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		$this->store         = $store;
		$this->notices       = $notices;
		$this->decisionRules = new EntityRelationDecisionRules();
	}//end __construct()

	/**
	 * Apply a validated decision-metadata edit: change the row, stamp the decider when
	 * the decision changed, and store it with its audit entry. Nothing is written when
	 * nothing changed.
	 *
	 * @param DecisionMetadataEdit $edit The stored relation, the validated fields and the acting user.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function apply(DecisionMetadataEdit $edit): EntityRelation {
		$actingUser    = ($edit->actingUser ?? $this->userSession->getUser());
		$changedFields = $this->decisionRules->applyDecisionChanges(relation: $edit->relation, fields: $edit->fields);
		$changedFields += $this->decisionRules->applyCapacityConfirmation(relation: $edit->relation, fields: $edit->fields, actingUser: $actingUser);
		if (count($changedFields) === 0) {
			return $edit->relation;
		}

		if (array_key_exists('decision', $changedFields) === true || array_key_exists('skipAnonymization', $changedFields) === true) {
			$this->decisionRules->stampDecider(relation: $edit->relation, actingUser: $actingUser);
		}
		$change     = new DecisionMetadataChange(relation: $edit->relation, changedFields: $changedFields, actingUser: $actingUser);
		return $this->recordDecisionChange(change: $change);
	}//end apply()

	/**
	 * Store a decision-metadata change with its audit entry, then notify listeners.
	 *
	 * Audit-invariant: every persisted state change MUST have an audit-trail
	 * entry. Both writes go in a single transaction so a failed audit INSERT
	 * rolls back the row UPDATE: clients see HTTP 500 instead of an
	 * undetectable audit gap. The event dispatch stays OUTSIDE the
	 * transaction (post-commit, informational; listener failures must not
	 * roll back).
	 *
	 * @param DecisionMetadataChange $change The relation, its changed fields and the acting user.
	 *
	 * @return EntityRelation The stored relation.
	 */
	private function recordDecisionChange(DecisionMetadataChange $change): EntityRelation {
		$this->store->db->beginTransaction();
		try {
			$relation = $this->store->mapper->update(entity: $change->relation);
			$this->emitDecisionMetadataAuditEntry(relation: $relation, change: $change);
			$this->store->db->commit();
		} catch (\Throwable $writeError) {
			$this->store->db->rollBack();
			$message = '[EntityRelationMapper] Transactional decision-metadata write failed, rolled back';
			$this->logDecisionFailure(message: $message, change: $change, error: $writeError);
			throw $writeError;
		}

		$this->notifyDecisionUpdated(relation: $relation, change: $change);
		return $relation;
	}//end recordDecisionChange()

	/**
	 * Tell listeners a relation's decision metadata changed.
	 *
	 * Downstream apps subscribe here (DocuDesk's publication-clearance-via-
	 * anonymise change creates a publicationConsent record whenever
	 * skipAnonymization flips false to true, so the 28-day Woo clock starts at
	 * decision time). A dispatch or listener failure MUST NOT roll back the
	 * persisted change: it is logged and the write stands, same contract as audit.
	 *
	 * @param EntityRelation         $relation The stored relation.
	 * @param DecisionMetadataChange $change   The change that was stored.
	 *
	 * @return void
	 */
	private function notifyDecisionUpdated(EntityRelation $relation, DecisionMetadataChange $change): void {
		try {
			$this->notices->entityEvents->entityRelationDecisionUpdated(
				update: new RelationDecisionUpdate(relation: $relation, changedFields: $change->changedFields, actingUser: $change->actingUser)
			);
		} catch (\Throwable $dispatchError) {
			$message = '[EntityRelationMapper] Failed to dispatch EntityRelationDecisionUpdatedEvent';
			$this->logDecisionFailure(message: $message, change: $change, error: $dispatchError);
		}
	}//end notifyDecisionUpdated()

	/**
	 * Log a failed decision-metadata write or dispatch with the relation and the changed keys.
	 *
	 * @param string                 $message The log message.
	 * @param DecisionMetadataChange $change  The change being stored.
	 * @param \Throwable             $error   The failure.
	 *
	 * @return void
	 */
	private function logDecisionFailure(string $message, DecisionMetadataChange $change, \Throwable $error): void {
		$this->logger->error(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'relation_id' => (int)$change->relation->getId(),
				'changedKeys' => array_keys($change->changedFields),
				'error' => $error->getMessage(),
			]
		);
	}//end logDecisionFailure()

	/**
	 * Emit one audit-trail entry summarising a decision-metadata write.
	 *
	 * The entry itself is built by DecisionMetadataChange::auditEntry(); the
	 * decision rules say which fields it records as changed.
	 *
	 * @param EntityRelation         $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields and the acting user (already resolved to the session user).
	 *
	 * @return void
	 */
	private function emitDecisionMetadataAuditEntry(EntityRelation $relation, DecisionMetadataChange $change): void {
		$this->notices->auditTrailMapper->insert(
			$change->auditEntry(changed: $this->decisionRules->decisionAuditChanged(relation: $relation, change: $change))
		);
	}//end emitDecisionMetadataAuditEntry()
}//end class
