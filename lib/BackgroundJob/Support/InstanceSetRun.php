<?php

/**
 * OpenRegister instance set run
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Import\InstanceSetActor;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;

/**
 * What an instance-set run needs: the job it runs and the administrator it signs in as.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class InstanceSetRun {
	/**
	 * Bundle the services.
	 *
	 * @param InstanceSetJobs  $jobs  Runs the job.
	 * @param InstanceSetActor $actor Finds the starting administrator and signs the job in as them.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly InstanceSetJobs $jobs,
		public readonly InstanceSetActor $actor,
	) {
	}//end __construct()
}//end class
