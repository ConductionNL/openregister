<?php

/**
 * OpenRegister ScheduleFlowWrites
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Scheduling;

/**
 * Where a schedule sync writes: the compiled flows, and the audit trail that records a change of identity.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
final readonly class ScheduleFlowWrites {
	/**
	 * Bundle the two writers.
	 *
	 * @param ScheduleFlowStore  $store The compiled flows.
	 * @param ScheduleAuditTrail $audit Records identity changes.
	 */
	public function __construct(
		public ScheduleFlowStore $store,
		public ScheduleAuditTrail $audit,
	) {
	}//end __construct()
}//end class
