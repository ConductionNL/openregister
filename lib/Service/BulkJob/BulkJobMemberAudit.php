<?php

/**
 * The audit entry of each member a bulk job wrote.
 *
 * Split out of BulkJobExecutor. A failed audit write is logged, never thrown:
 * the object write already happened.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use Psr\Log\LoggerInterface;

/**
 * Writes the `bulk.applied` audit entry of one member.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobMemberAudit {
	/**
	 * Constructor.
	 *
	 * @param ObjectAuditRecorderInterface $recorder Core's object audit port.
	 * @param LoggerInterface              $logger   Logger for a failed audit write.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function __construct(
		private readonly ObjectAuditRecorderInterface $recorder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the member's own audit entry, referencing the job.
	 *
	 * The job is one audited act and every member carries its own entry, so
	 * the reason the operator typed is readable from the object as well as
	 * from the job (D-7).
	 *
	 * @param BulkJob $job The job.
	 * @param ObjectEntity $object The object that was written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function record(BulkJob $job, ObjectEntity $object): void {
		try {
			$this->recorder->writeObjectEvent(entry: $this->auditEntry(job: $job, object: $object));
		} catch (\Throwable $exception) {
			// The write already happened. Losing the extra entry is bad;
			// pretending the write did not happen would be worse.
			$this->logger->error(
				message: '[BulkJobExecutor] Could not write the member audit entry',
				context: [
					'job' => $job->getUuid(),
					'object' => $object->getUuid(),
					'error' => $exception->getMessage(),
				]
			);
		}
	}//end record()

	/**
	 * The audit entry for one member the job wrote.
	 *
	 * @param BulkJob      $job    The job
	 * @param ObjectEntity $object The object that was written
	 *
	 * @return ObjectAuditEntry The entry
	 */
	private function auditEntry(BulkJob $job, ObjectEntity $object): ObjectAuditEntry {
		return new ObjectAuditEntry(
			object: $object,
			action: 'bulk.applied',
			context: [
				'bulkJob' => $job->getUuid(),
				'bulkAction' => $job->getAction(),
				'reason' => $job->getJustification(),
			],
			actorId: $job->getStartedBy()
		);
	}//end auditEntry()
}//end class
