<?php

/**
 * OpenRegister schedule sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OnDiskSchedulesInterface;

/**
 * The schedules the on-disk manifests declare and the compiled flows.
 *
 * @spec exclude Constructor bundle for the ReportUnpublishedSchedules repair step, no behaviour of its own.
 */
final class ScheduleSources {
	/**
	 * Bundle the two.
	 *
	 * @param OnDiskSchedulesInterface   $manifests The schedules the on-disk manifests declare.
	 * @param ScheduleFlowStoreInterface $flows     The compiled flows.
	 *
	 * @spec exclude Constructor bundle for the ReportUnpublishedSchedules repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly OnDiskSchedulesInterface $manifests,
		public readonly ScheduleFlowStoreInterface $flows,
	) {
	}//end __construct()
}//end class
