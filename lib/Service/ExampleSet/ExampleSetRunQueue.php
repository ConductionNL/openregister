<?php

/**
 * OpenRegister Example Set Run Queue
 *
 * What queues and stamps an example-set run: the job list, the set lock and the clock.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;

/**
 * The job list that queues a run, the lock that keeps one run per set, and the clock that stamps it.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
final class ExampleSetRunQueue {
	/**
	 * Constructor.
	 *
	 * @param IJobList       $jobs Queues the run.
	 * @param ExampleSetLock $lock One run of a set at a time.
	 * @param ITimeFactory   $time Stamps the run.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function __construct(
		public readonly IJobList $jobs,
		public readonly ExampleSetLock $lock,
		public readonly ITimeFactory $time,
	) {
	}//end __construct()
}//end class
