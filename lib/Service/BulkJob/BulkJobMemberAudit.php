<?php

/**
 * OpenRegister Bulk Job Member Audit
 *
 * The audit entry a bulk job writes for each object it changed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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

/**
 * Builds the `bulk.applied` audit entry of one member.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobMemberAudit {

	/**
	 * The audit entry for one member the job wrote.
	 *
	 * @param BulkJob      $job    The job
	 * @param ObjectEntity $object The object that was written
	 *
	 * @return ObjectAuditEntry The entry, attributed to the job's starter
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function entry(BulkJob $job, ObjectEntity $object): ObjectAuditEntry {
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
	}//end entry()
}//end class
