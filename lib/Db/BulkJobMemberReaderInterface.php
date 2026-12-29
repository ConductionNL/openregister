<?php

/**
 * BulkJobMemberReaderInterface: read the members of one bulk job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Read the members of one bulk job: the members themselves, one member by its
 * object, and the uuids the job holds or wrote.
 *
 * A role of BulkJobMemberMapperInterface, which extends it; the registrar binds
 * it to BulkJobMemberMapper.
 */
interface BulkJobMemberReaderInterface {

	/**
	 * Find the members of a job, optionally filtered by outcome.
	 *
	 * @param int $jobId The job id.
	 * @param OutcomeFilter|null $filter Optional outcome and page.
	 *
	 * @return BulkJobMember[] The members.
	 */
	public function findByJob(int $jobId, ?OutcomeFilter $filter = null): array;

	/**
	 * Find one member of a job by the object it covers.
	 *
	 * The reversal reads the original job's member row to learn what that job
	 * wrote and what it wrote over.
	 *
	 * @param int    $jobId      The job id.
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return BulkJobMember|null The member, or null when the job never held it.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function findByJobAndObject(int $jobId, string $objectUuid): ?BulkJobMember;

	/**
	 * The uuids already held by a job, for the commit-time delta.
	 *
	 * @param int $jobId The job id.
	 *
	 * @return array<int, string> The member uuids.
	 */
	public function findUuidsByJob(int $jobId): array;

	/**
	 * The uuids of the members a job actually WROTE.
	 *
	 * The selection of a reversal. A member the job skipped, refused or never
	 * reached has nothing to undo, and putting it in the reversal would report
	 * a hundred members where twelve were written (D-1).
	 *
	 * The test is `applied_at`, never the outcome column: a previewed member
	 * carries outcome `applied` and has not been written.
	 *
	 * @param int $jobId The job id.
	 *
	 * @return array<int, string> The written members' uuids, in id order.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function findWrittenUuidsByJob(int $jobId): array;
}//end interface
