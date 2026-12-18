<?php

/**
 * EntityMentionDecisionFieldsInterface: one role of EntityMentionDecisionsInterface.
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

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCP\IUser;

/**
 * Update the decision-only fields of a mention, with one audit entry per real change.
 */
interface EntityMentionDecisionFieldsInterface {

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
	 * @param EntityRelationInterface $relation   The pre-loaded relation row (callers handle find/404).
	 * @param array<string, mixed>    $fields     Subset of the decision whitelist keys with new values.
	 * @param IUser|null              $actingUser Explicit acting user; without one it falls back to the session
	 *                                            user, and without a session user the audit entry records the
	 *                                            actor as 'system'.
	 *
	 * @return EntityRelationInterface The (possibly unchanged) row.
	 *
	 * @throws CustomValidationException When a whitelist or shape violation
	 *                                   is detected.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#requirement-entityrelationmapperupdatedecisionmetadata-must-be-the-single-audited-write-path-for-the-whitelist-fields
	 */
	public function updateDecisionMetadata(EntityRelationInterface $relation, array $fields, ?IUser $actingUser = null): EntityRelationInterface;
}//end interface
