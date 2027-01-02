<?php

/**
 * The audit trail an erasure rewrites
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;

/**
 * The object's stored diffs and the hash chain that is re-sealed after they are rewritten.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
final class AuditTrailAccess {
	/**
	 * Constructor.
	 *
	 * @param AuditDiffStoreInterface $store The object's stored diffs.
	 * @param AuditResealInterface    $chain The hash chain.
	 */
	public function __construct(
		public readonly AuditDiffStoreInterface $store,
		public readonly AuditResealInterface $chain,
	) {
	}//end __construct()
}//end class
