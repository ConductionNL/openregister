<?php

/**
 * Instance set job services
 *
 * The queue, serialiser, loader and encryption InstanceSetJobs works with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
use OCP\BackgroundJob\IJobList;

/**
 * Readonly bundle of the services InstanceSetJobs queues, writes, loads and encrypts a set with.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
 */
final class InstanceSetJobsServices {
	/**
	 * Constructor.
	 *
	 * @param IJobList                   $jobList    The background job queue.
	 * @param InstanceSetSerialiser      $serialiser Writes the set.
	 * @param InstanceSetLoader          $loader     Loads the set.
	 * @param InstanceSetEncryption|null $encryption Turns an encryption choice into what a job may carry.
	 */
	public function __construct(
		public readonly IJobList $jobList,
		public readonly InstanceSetSerialiser $serialiser,
		public readonly InstanceSetLoader $loader,
		public readonly ?InstanceSetEncryption $encryption=null,
	) {
	}//end __construct()
}//end class
