<?php

/**
 * OpenRegister EntityRelationDecisionSinks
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

/**
 * Where a decision-metadata write goes besides the row: its audit entry and its
 * notices. Injected into EntityRelationMapper as one dependency.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionSinks {
	/**
	 * Constructor.
	 *
	 * @param EntityRelationDecisionAudit   $audit   The acting user and the audit-trail entry.
	 * @param EntityRelationDecisionNotices $notices The listener event and the failure log.
	 */
	public function __construct(
		public readonly EntityRelationDecisionAudit $audit,
		public readonly EntityRelationDecisionNotices $notices,
	) {
	}//end __construct()
}//end class
