<?php

/**
 * OpenRegister example set run services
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

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCP\BackgroundJob\IJobList;

/**
 * The service that performs an example set run and the job list a deferred run is queued on again.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetRunServices {
	/**
	 * Bundle the services.
	 *
	 * @param ExampleSetAdminServiceInterface $service Performs the run.
	 * @param IJobList                        $jobs    Re-queues a deferred run.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function __construct(
		public readonly ExampleSetAdminServiceInterface $service,
		public readonly IJobList $jobs,
	) {
	}//end __construct()
}//end class
