<?php

/**
 * EntityRelationDecisionMetadataInterface: edits the decision metadata of an entity relation.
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
use OCP\IUser;

/**
 * Edits the decision metadata (bases, skip flag) of an entity relation row.
 *
 * A role of {@see EntityRelationMapperInterface}, which extends it.
 */
interface EntityRelationDecisionMetadataInterface {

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
	 * @param DecisionMetadataEdit|EntityRelationInterface $edit       The pre-loaded relation row (callers handle
	 *                                                                 find/404), the whitelist keys with new values
	 *                                                                 and the optional explicit acting user; or the
	 *                                                                 relation alone, with $fields and $actingUser.
	 * @param array<string, mixed>|null                    $fields     The decision fields, when $edit is a relation.
	 * @param IUser|null                                   $actingUser The acting user, when $edit is a relation;
	 *                                                                 without one it falls back to the session user,
	 *                                                                 and without a session user the audit entry
	 *                                                                 records the actor as 'system'.
	 *
	 * @return EntityRelation The (possibly unchanged) row.
	 *
	 * @throws \OCA\OpenRegister\Exception\CustomValidationException When a whitelist or shape violation
	 *                                   is detected.
	 */
	public function updateDecisionMetadata(
		DecisionMetadataEdit|EntityRelationInterface $edit,
		?array $fields = null,
		?IUser $actingUser = null,
	): EntityRelation;
}//end interface
