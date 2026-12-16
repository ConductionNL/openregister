<?php

/**
 * EntityMentionDecisionLinkInterface: one role of EntityMentionDecisionsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Files;

use OCA\OpenRegister\Exception\DecisionConflictException;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;

/**
 * Point a mention at its current decision object, optionally as a compare-and-swap.
 */
interface EntityMentionDecisionLinkInterface {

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
	 * @param EntityRelationInterface $relation     The relation.
	 * @param string                  $decisionUuid The decision's uuid.
	 * @param string|null             $expectedUuid The link the caller read before deciding; only read when guarded.
	 * @param bool                    $guarded      Whether to write only while the stored link is still `$expectedUuid`.
	 *
	 * @return EntityRelationInterface The stored relation.
	 *
	 * @throws DecisionConflictException When guarded and the stored link changed in the meantime.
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
	): EntityRelationInterface;
}//end interface
