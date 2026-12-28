<?php

/**
 * OpenRegister declared job sources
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

use OCP\BackgroundJob\IJobList;
use Psr\Container\ContainerInterface;

/**
 * The job list to reconcile and the container that resolves each declared job.
 *
 * @spec exclude Constructor bundle for the ReconcileDeclaredBackgroundJobs repair step, no behaviour of its own.
 */
final class DeclaredJobSources {
	/**
	 * Bundle the two.
	 *
	 * @param IJobList           $jobList   The Nextcloud job list.
	 * @param ContainerInterface $container DI container, used to resolve job classes lazily.
	 *
	 * @spec exclude Constructor bundle for the ReconcileDeclaredBackgroundJobs repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly IJobList $jobList,
		public readonly ContainerInterface $container,
	) {
	}//end __construct()
}//end class
