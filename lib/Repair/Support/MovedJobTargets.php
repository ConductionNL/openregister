<?php

/**
 * OpenRegister moved job targets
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

use OCA\OpenRegister\Kernel\Contracts\Configuration\MovedJobStateInterface;
use OCP\BackgroundJob\IJobList;

/**
 * The Nextcloud job list a repair step repoints moved jobs in, and the per-class job state it carries over.
 *
 * @spec exclude Upgrade plumbing for moved job classes; no capability spec covers the job list.
 */
final readonly class MovedJobTargets {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IJobList               $jobList The Nextcloud job list.
	 * @param MovedJobStateInterface $state   The schedule and run log kept per job class.
	 *
	 * @spec exclude Upgrade plumbing for moved job classes; no capability spec covers the job list.
	 */
	public function __construct(
		public IJobList $jobList,
		public MovedJobStateInterface $state,
	) {
	}//end __construct()
}//end class
