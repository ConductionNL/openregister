<?php
/**
 * AuditEntry: one entry Core puts on the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * What happened, who did it and to what, before the audit trail stores and seals it.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditEntry {

	/**
	 * Constructor.
	 *
	 * @param string            $uuid    The entry's own uuid.
	 * @param AuditChange       $change  What happened, when, and to what.
	 * @param AuditActor        $actor   Who did it, and in which organisation.
	 * @param AuditFlowHop|null $flowHop The flow run step it happened in, when a flow did it.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly AuditChange $change,
		public readonly AuditActor $actor,
		public readonly ?AuditFlowHop $flowHop = null,
	) {
	}//end __construct()
}//end class
