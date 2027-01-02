<?php

/**
 * BaseImportRunServices: the queue, records and planner a whole-base import runs on.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCP\BackgroundJob\IJobList;

/**
 * The services BaseImportRun needs to queue and run a confirmed base, so its constructor takes one bundle.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseImportRunServices {

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface $records The bulk job records.
	 * @param IJobList            $jobList The background job queue.
	 * @param BaseImportPlanner   $planner Reads, proposes and orders the base.
	 * @param BaseImportWriters   $writers Write the register, the schemas and each table.
	 */
	public function __construct(
		public readonly RunRecordsInterface $records,
		public readonly IJobList $jobList,
		public readonly BaseImportPlanner $planner,
		public readonly BaseImportWriters $writers,
	) {
	}//end __construct()
}//end class
