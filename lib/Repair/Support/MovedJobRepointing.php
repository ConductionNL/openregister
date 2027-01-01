<?php

/**
 * OpenRegister moved job repointing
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

use Psr\Log\LoggerInterface;

/**
 * The job list targets and the logger a repair step repoints moved jobs with.
 *
 * @spec exclude Upgrade plumbing for moved job classes; no capability spec covers the job list.
 */
final readonly class MovedJobRepointing {
	/**
	 * Bundle the collaborators.
	 *
	 * @param MovedJobTargets $targets The job list and the per-class job state.
	 * @param LoggerInterface $logger  Logger.
	 *
	 * @spec exclude Upgrade plumbing for moved job classes; no capability spec covers the job list.
	 */
	public function __construct(
		public MovedJobTargets $targets,
		public LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
