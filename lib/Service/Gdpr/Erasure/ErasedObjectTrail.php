<?php

/**
 * The audit-trail side of an erasure: the subject's values leave an erased object's trail
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\SubjectMatch;
use OCA\OpenRegister\Service\Gdpr\SubjectRecords;

/**
 * Hands an erased object, live or soft-deleted, to {@see AuditTrailPseudonymiser},
 * attributed to the acting user, and finds a soft-deleted object the caller may read.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
class ErasedObjectTrail {
	/**
	 * Constructor.
	 *
	 * @param AuditTrailPseudonymiser $pseudonymiser Rewrites the object's audit diffs.
	 * @param SubjectRecords          $records       Scoped loads and the acting user.
	 */
	public function __construct(
		private readonly AuditTrailPseudonymiser $pseudonymiser,
		private readonly SubjectRecords $records,
	) {
	}//end __construct()

	/**
	 * Take the subject's values out of the matched object's audit trail.
	 *
	 * @param SubjectMatch $match     The erased object and the GdprEntity hits.
	 * @param string       $subjectId Subject identifier value.
	 *
	 * @return array<int, int> The ids of the rewritten entries.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-distinguish-data-subject-from-deleting-actor
	 */
	public function pseudonymise(SubjectMatch $match, string $subjectId): array {
		$subject = new ErasedValues(
			values: $match->valuesFor(subjectId: $subjectId),
			actorId: (string) $this->records->writer->currentUserId()
		);

		return $this->pseudonymiser->pseudonymise(
			erasure: new TrailErasure(objectUuid: (string) $match->object->getUuid(), subject: $subject)
		);
	}//end pseudonymise()

	/**
	 * The index entry's object when it is soft-deleted and the caller may read it.
	 *
	 * @param array{object_id: int, object_uuid: string} $entry Grouped index entry.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
	 */
	public function deletedObject(array $entry): ?ObjectEntity {
		return $this->records->loader->loadDeletedEntry(entry: $entry);
	}//end deletedObject()
}//end class
