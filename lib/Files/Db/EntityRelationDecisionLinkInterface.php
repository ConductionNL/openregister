<?php

/**
 * EntityRelationDecisionLinkInterface: links an entity relation to a decision.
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

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;

/**
 * Links an entity relation row to the decision that covers it.
 *
 * A role of {@see EntityRelationMapperInterface}, which extends it.
 */
interface EntityRelationDecisionLinkInterface {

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
	public function linkDecision(
		EntityRelationInterface $relation,
		string $decisionUuid,
		?string $expectedUuid = null,
		bool $guarded = false,
	): EntityRelation;
}//end interface
