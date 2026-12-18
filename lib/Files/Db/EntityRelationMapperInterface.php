<?php

/**
 * EntityRelationMapperInterface: the public surface of EntityRelationMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Db\DecisionMetadataEdit;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCP\IUser;

/**
 * Every public method of EntityRelationMapper: its role interfaces plus the methods that name a Core
 * row type (EntityRelation, DecisionMetadataEdit). Those stay here, because a role file in Files that
 * named a Core class would add a Files -> Core component edge. Callers depend on this interface or on
 * the role they use, not on the class.
 *
 * It extends the Files port EntityMentionDecisionsInterface, which other areas ask in Kernel types;
 * here the same methods return the stored EntityRelation row.
 */
interface EntityRelationMapperInterface extends
	EntityRelationLookupInterface,
	EntityRelationRedactionReadsInterface,
	EntityRelationWritesInterface,
	EntityMentionDecisionsInterface
{

	/**
	 * Find a single entity relation by its primary id.
	 *
	 * QBMapper exposes `find()` via a `@method` docblock only; concrete
	 * mappers add it themselves when needed. This implementation wraps the
	 * inherited protected `findEntity()` so HTTP/DI callers get a typed
	 * 404 path (`DoesNotExistException`) for unknown ids.
	 *
	 * @param int $id The relation row id.
	 *
	 * @return EntityRelation The matching row.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When $id does not resolve.
	 */
	#[\Override]
	public function find(int $id): EntityRelation;

	/**
	 * Update operator-decision metadata on an EntityRelation row.
	 *
	 * Single audited write path for the two decision-only fields:
	 *   - `bases` (?array) — UUIDs of legal grondslagen
	 *   - `skipAnonymization` (bool) — opt-out from the next anonymise pass
	 *
	 * Strict whitelist: any other key in `$fields` causes a
	 * `CustomValidationException`. Shape validation: `bases` MUST be
	 * null or array<string>; `skipAnonymization` MUST be a bool.
	 *
	 * Diff-aware: if every supplied value matches the current row state,
	 * the method returns the unchanged row and writes NO audit entry
	 * (semantic no-op). Empty `$fields` is also a no-op.
	 *
	 * Otherwise the row is updated and exactly one audit-trail entry is
	 * emitted via the OpenRegister immutable audit subsystem (ADR-022),
	 * capturing the acting user UID (per ADR-005, the UID — NOT the
	 * display name in the structured changed-fields payload), the
	 * timestamp, the subject (table + row id), and only the fields that
	 * actually changed.
	 *
	 * Takes either a DecisionMetadataEdit, or the relation, the fields and the acting user as the port
	 * declares them; a relation that is not the stored row is read by its id first.
	 *
	 * @param DecisionMetadataEdit|EntityRelationInterface $relation   The pre-loaded relation row (callers handle
	 *                                                                 find/404), the whitelist keys with new values
	 *                                                                 and the optional explicit acting user; or the
	 *                                                                 relation alone, with $fields and $actingUser.
	 * @param array<string, mixed>|null                    $fields     The decision fields, when $relation is not an edit.
	 * @param IUser|null                                   $actingUser The acting user, when $relation is not an edit;
	 *                                                                 without one it falls back to the session user,
	 *                                                                 and without a session user the audit entry
	 *                                                                 records the actor as 'system'.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 *
	 * @throws \OCA\OpenRegister\Exception\CustomValidationException When a whitelist or shape violation
	 *                                   is detected.
	 */
	#[\Override]
	public function updateDecisionMetadata(
		DecisionMetadataEdit|EntityRelationInterface $relation,
		?array $fields = null,
		?IUser $actingUser = null,
	): EntityRelation;

	/**
	 * Link a relation to its current decision object.
	 *
	 * The decision itself (who, when, verdict, note) is its own object in
	 * `openregister_decisions` (decision 197); the relation only points at it.
	 * The audit trail of the verdict stays with `updateDecisionMetadata()`.
	 *
	 * With `$guarded`, the link is a compare-and-swap: it is written only while
	 * the stored link is still `$expectedUuid` (null: none), so two reviewers
	 * taking a first decision at once cannot both link theirs.
	 *
	 * A relation that is not the stored row is read by its id first.
	 *
	 * @param EntityRelationInterface $relation     The relation.
	 * @param string                  $decisionUuid The decision's uuid.
	 * @param string|null             $expectedUuid The link the caller read before deciding; only read when guarded.
	 * @param bool                    $guarded      Whether to write only while the stored link is still `$expectedUuid`.
	 *
	 * @return EntityRelation The stored relation.
	 *
	 * @throws \OCA\OpenRegister\Exception\DecisionConflictException When guarded and the stored link changed in the meantime.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The default keeps every unguarded caller unchanged; the guard is one
	 * extra statement, not a second behaviour.
	 */
	#[\Override]
	public function linkDecision(
		EntityRelationInterface $relation,
		string $decisionUuid,
		?string $expectedUuid = null,
		bool $guarded = false,
	): EntityRelation;
}//end interface
