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

use OCA\OpenRegister\Exception\DecisionConflictException;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Stores a decision-metadata edit on an entity relation: validates it, applies it,
 * writes the row and its audit entry in one transaction, then tells listeners.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionWriter {
	/**
	 * Applies the edit's fields to the relation.
	 *
	 * @var EntityRelationDecisionRules
	 */
	private readonly EntityRelationDecisionRules $decisionRules;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection               $db    The connection whose transaction spans the row and its audit entry.
	 * @param EntityRelationDecisionSinks $sinks The audit entry and the notices of a write.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly EntityRelationDecisionSinks $sinks,
	) {
		$this->decisionRules = new EntityRelationDecisionRules();
	}//end __construct()

	/**
	 * Apply a decision-metadata edit: validate its fields, change the row, stamp the
	 * decider when the decision changed, and store it with its audit entry. Nothing is
	 * written when nothing changed.
	 *
	 * @param DecisionMetadataEdit $edit  The stored relation, the fields and the acting user.
	 * @param EntityRelationMapper $store Stores the relation row.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 *
	 * @throws \OCA\OpenRegister\Exception\CustomValidationException When a whitelist or shape violation is detected.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function apply(DecisionMetadataEdit $edit, EntityRelationMapper $store): EntityRelation {
		$this->decisionRules->assertDecisionFieldsValid(fields: $edit->fields);
		$actingUser    = $this->sinks->audit->actor(actingUser: $edit->actingUser);
		$changedFields = $this->decisionRules->applyDecisionChanges(relation: $edit->relation, fields: $edit->fields);
		$changedFields += $this->decisionRules->applyCapacityConfirmation(relation: $edit->relation, fields: $edit->fields, actingUser: $actingUser);
		if (count($changedFields) === 0) {
			return $edit->relation;
		}

		if (array_key_exists('decision', $changedFields) === true || array_key_exists('skipAnonymization', $changedFields) === true) {
			$this->decisionRules->stampDecider(relation: $edit->relation, actingUser: $actingUser);
		}

		$change = new DecisionMetadataChange(relation: $edit->relation, changedFields: $changedFields, actingUser: $actingUser);
		return $this->record(change: $change, store: $store);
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
	 * @param EntityRelationMapper   $store  Stores the relation row.
	 *
	 * @return EntityRelation The stored relation.
	 */
	private function record(DecisionMetadataChange $change, EntityRelationMapper $store): EntityRelation {
		$this->db->beginTransaction();
		try {
			$relation = $store->update(entity: $change->relation);
			$this->sinks->audit->record(change: $change, changed: $this->decisionRules->decisionAuditChanged(relation: $relation, change: $change));
			$this->db->commit();
		} catch (Throwable $writeError) {
			$this->db->rollBack();
			$this->sinks->notices->writeFailed(change: $change, error: $writeError);
			throw $writeError;
		}

		$this->sinks->notices->announce(relation: $relation, change: $change);
		return $relation;
	}//end record()

	/**
	 * Run a link update only while the stored link is still the expected one.
	 *
	 * @param IQueryBuilder $qb           The link update.
	 * @param string|null   $expectedUuid The link the caller read before deciding (null: none).
	 *
	 * @return void
	 *
	 * @throws DecisionConflictException When the stored link changed in the meantime.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 */
	public function swapLink(IQueryBuilder $qb, ?string $expectedUuid): void {
		$qb->andWhere($this->storedLinkIs(qb: $qb, expectedUuid: $expectedUuid));

		if ($qb->executeStatement() === 0) {
			throw new DecisionConflictException(message: 'The relation was decided by somebody else in the meantime.');
		}
	}//end swapLink()

	/**
	 * The condition "the stored decision link is still what the caller read".
	 *
	 * @param IQueryBuilder $qb The query builder the condition is for.
	 * @param string|null $expectedUuid The link the caller read; null or empty means none.
	 *
	 * @return ICompositeExpression|string The condition for `andWhere()`.
	 */
	private function storedLinkIs(IQueryBuilder $qb, ?string $expectedUuid): ICompositeExpression|string {
		if ($expectedUuid !== null && $expectedUuid !== '') {
			return $qb->expr()->eq('decision_uuid', $qb->createNamedParameter($expectedUuid));
		}

		return $qb->expr()->orX($qb->expr()->isNull('decision_uuid'), $qb->expr()->eq('decision_uuid', $qb->createNamedParameter('')));
	}//end storedLinkIs()
}//end class
