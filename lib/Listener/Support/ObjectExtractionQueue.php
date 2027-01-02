<?php

/**
 * OpenRegister object extraction queue
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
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

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExtractionDeferralInterface;
use OCA\OpenRegister\Listener\ObjectExtractionRun;
use OCP\BackgroundJob\IJobList;

/**
 * Queues an object's text extraction for the background: into the deferral buffer, or under the kill switch as one job.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
final readonly class ObjectExtractionQueue {
	/**
	 * Bundle the two queues.
	 *
	 * @param IJobList                          $jobList  Job list for one ObjectTextExtractionJob per object.
	 * @param ObjectExtractionDeferralInterface $deferral Buffers object ids into chunk jobs.
	 */
	public function __construct(
		private IJobList $jobList,
		private ObjectExtractionDeferralInterface $deferral,
	) {
	}//end __construct()

	/**
	 * Hand the object to the deferral buffer, or under the kill switch queue
	 * one ObjectTextExtractionJob for it.
	 *
	 * An object saved twice before its chunk is flushed is queued once. The
	 * chunk entry carries the object's uuid, which, unlike the numeric id, is
	 * unique across magic tables (openregister#17397).
	 *
	 * @param ObjectExtractionRun $run The object ID and UUID to extract.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	public function enqueue(ObjectExtractionRun $run): void {
		$objectId = $run->objectId;
		if ($this->deferral->isDeferralEnabled() === true) {
			$this->deferral->deferObjectExtraction(objectId: $objectId, objectUuid: $run->objectUuid);
			return;
		}

		$this->jobList->add(job: ProcessesJobHandlesInterface::OBJECT_TEXT_EXTRACTION, argument: ['object_id' => $objectId]);
	}//end enqueue()
}//end class
