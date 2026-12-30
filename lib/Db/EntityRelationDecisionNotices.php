<?php

/**
 * OpenRegister entity relation decision notices
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;

/**
 * Where a stored decision-metadata change is told: the audit trail and the listeners.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionNotices {
	/**
	 * Bundle the notices.
	 *
	 * @param RetainedAuditRowInterface $auditTrailMapper Core's audit-row port.
	 * @param RecordEventsInterface     $entityEvents     Announces the decision-metadata write to listeners.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly RetainedAuditRowInterface $auditTrailMapper,
		public readonly RecordEventsInterface $entityEvents,
	) {
	}//end __construct()
}//end class
