<?php

/**
 * OpenRegister EntityRelationDecisionAudit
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

use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The audit side of a decision-metadata write: who acted, and the one audit-trail
 * entry that records the change.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionAudit {
	/**
	 * Constructor.
	 *
	 * @param RetainedAuditRowInterface $auditTrailMapper Core's audit-row port.
	 * @param IUserSession              $userSession      Session user lookup for the audit-trail actor.
	 */
	public function __construct(
		private readonly RetainedAuditRowInterface $auditTrailMapper,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The user a decision is recorded for: the explicit acting user, else the session user.
	 *
	 * @param IUser|null $actingUser The explicit acting user, if any.
	 *
	 * @return IUser|null The acting user, or null when there is neither.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function actor(?IUser $actingUser): ?IUser {
		return ($actingUser ?? $this->userSession->getUser());
	}//end actor()

	/**
	 * Store the audit-trail entry of a decision-metadata change.
	 *
	 * @param DecisionMetadataChange $change  The change and its acting user.
	 * @param array<string, mixed>   $changed The subject and per-field diff the entry records.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function record(DecisionMetadataChange $change, array $changed): void {
		$this->auditTrailMapper->insert($change->auditEntry(changed: $changed));
	}//end record()
}//end class
